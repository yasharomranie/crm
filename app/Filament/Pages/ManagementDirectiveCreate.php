<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Enums\SecretariatRole;
use App\Models\Department;
use App\Models\SecretariatMembership;
use BackedEnum;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ManagementDirectiveCreate extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.pages.management-directive-create';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlusCircle;
    protected static string|\UnitEnum|null $navigationGroup = 'دبیرخانه هوشمند مدیریت';
    protected static ?string $navigationLabel = 'ثبت دستور';
    protected static ?string $title = 'ثبت دستور مدیریت';
    protected static ?int $navigationSort = 2;

    public array $data = [];

    public static function canAccess(): bool
    {
        $user = Auth::user();
        return $user && $user->is_active && static::issuerMemberships()->exists();
    }

    private static function issuerMemberships()
    {
        return SecretariatMembership::where('user_id', Auth::id())->where('is_active', true)
            ->whereIn('role', [SecretariatRole::Chair->value, SecretariatRole::InternalManager->value]);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(['priority' => 'normal', 'confidential' => false]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('company_id')->label('سازمان')->required()->live()
                ->options(fn () => static::issuerMemberships()->with('company')->get()
                    ->mapWithKeys(fn ($member) => [$member->company_id => $member->company->name])->all()),
            Select::make('department_id')->label('واحد')->searchable()
                ->options(fn (Get $get) => $get('company_id') && static::issuerMemberships()->where('company_id', $get('company_id'))->exists()
                    ? Department::where('company_id', $get('company_id'))->orderBy('name')->pluck('name', 'id')->all() : []),
            TextInput::make('title')->label('عنوان دستور')->required()->maxLength(191),
            Textarea::make('description')->label('شرح دستور')->required()->maxLength(12000),
            Textarea::make('expected_result')->label('نتیجه مورد انتظار و معیار تحویل')->required()->maxLength(6000),
            Select::make('assigned_to')->label('مسئول اصلی')->searchable()->options(fn (Get $get) => $this->participants($get('company_id'))),
            Select::make('supervisor_id')->label('ناظر')->searchable()->options(fn (Get $get) => $this->participants($get('company_id'))),
            Select::make('priority')->label('اولویت')->options(['normal'=>'عادی','important'=>'مهم','urgent'=>'فوری','critical'=>'بحرانی'])->required(),
            DateTimePicker::make('due_at')->jalali()->label('مهلت انجام')->displayFormat('Y/m/d H:i'),
            Toggle::make('confidential')->label('محرمانه'),
        ]);
    }

    private function participants($company): array
    {
        if (! $company || ! static::issuerMemberships()->where('company_id', $company)->exists()) { return []; }
        return SecretariatMembership::where('company_id', $company)->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))->with('user')->get()
            ->mapWithKeys(fn ($member) => [$member->user_id => $member->user->name])->all();
    }

    public function saveDraft(): void
    {
        $this->submitDirective(false);
    }

    public function issue(): void
    {
        $this->submitDirective(true);
    }

    private function submitDirective(bool $issue): void
    {
        abort_unless(static::canAccess(), 403);
        app(DirectiveCreator::class)->create(Auth::user(), $this->form->getState(), $issue);
        Notification::make()->title($issue ? 'دستور صادر شد' : 'پیش‌نویس ثبت شد')->success()->send();
        $this->redirect(ManagementSecretariatDashboard::getUrl());
    }
}
