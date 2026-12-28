<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\CommissionAgenda;
use App\Models\SecretariatCommission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Enums\SecretariatRole;
use App\Models\Department;
use App\Models\SecretariatMembership;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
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
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ManagementDirectiveCreate extends Page implements HasForms
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }

    public static function accessControlPermission(): string { return 'management-directive-create.access'; }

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
        return $user && $user->is_active && static::moduleAccess() && static::issuerMemberships()->exists();
    }

    private static function issuerMemberships()
    {
        return SecretariatMembership::where('user_id', Auth::id())->where('is_active', true)
            ->whereIn('role', [SecretariatRole::Chair->value, SecretariatRole::InternalManager->value]);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(['priority' => 'normal', 'confidential' => false, 'route' => 'direct']);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('۱. سازمان و نحوه ارجاع')
                ->description('ابتدا مقصد و مسیر دستور را مشخص کنید.')
                ->schema([
                    Select::make('company_id')->label('سازمان')->required()->live()
                        ->helperText('الزامی؛ سازمان صادرکننده دستور.')
                        ->options(fn () => static::issuerMemberships()->with('company')->get()
                            ->mapWithKeys(fn ($member) => [$member->company_id => $member->company->name])->all()),
                    Select::make('department_id')->label('واحد سازمانی (اختیاری)')->searchable()
                        ->options(fn (Get $get) => $get('company_id') && static::issuerMemberships()->where('company_id', $get('company_id'))->exists()
                            ? Department::where('company_id', $get('company_id'))->orderBy('name')->pluck('name', 'id')->all() : []),
                    Select::make('route')->label('مسیر ارجاع')->options(['direct'=>'مستقیم','commission'=>'کمیسیون'])->required()->live()
                        ->helperText('الزامی؛ مستقیم به مسئول اجرا یا ارجاع به کمیسیون.'),
                    Select::make('commission_id')->label('کمیسیون مقصد')->visible(fn (Get $get) => $get('route') === 'commission')
                        ->helperText('هنگام صدور دستور با مسیر کمیسیون الزامی است.')
                        ->options(fn (Get $get) => $get('company_id') && static::issuerMemberships()->where('company_id', $get('company_id'))->exists()
                            ? SecretariatCommission::where('company_id', $get('company_id'))->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : []),
                ])->columns(['default'=>1,'lg'=>2])->columnSpanFull(),
            Section::make('۲. شرح کار و معیار تحویل')
                ->description('دستور را روشن و قابل سنجش بنویسید.')
                ->schema([
                    TextInput::make('title')->label('عنوان دستور')->required()->maxLength(191)
                        ->placeholder('مثلاً: تهیه گزارش هفتگی عملکرد فروش')->helperText('الزامی؛ عنوان کوتاه و روشن.')->columnSpanFull(),
                    Textarea::make('description')->label('شرح دستور')->required()->maxLength(12000)->rows(5)
                        ->placeholder('مسئول اجرا دقیقاً چه کاری باید انجام دهد؟')->helperText('الزامی؛ جزئیات و محدوده کار.')->columnSpanFull(),
                    Textarea::make('expected_result')->label('نتیجه مورد انتظار و معیار تحویل')->required()->maxLength(6000)->rows(4)
                        ->placeholder('خروجی مورد انتظار، معیار پذیرش و نحوه ارائه گزارش')->helperText('الزامی؛ معیار پایان کار.')->columnSpanFull(),
                ])->columnSpanFull(),
            Section::make('۳. مسئولیت، اولویت و مهلت')
                ->description('برای دستور مستقیم، مسئول اصلی و مهلت را پیش از صدور تعیین کنید.')
                ->schema([
                    Select::make('assigned_to')->label('مسئول اصلی')->searchable()->options(fn (Get $get) => $this->participants($get('company_id')))
                        ->helperText('هنگام صدور مستقیم الزامی؛ برای پیش‌نویس اختیاری.'),
                    Select::make('supervisor_id')->label('ناظر (اختیاری)')->searchable()->options(fn (Get $get) => $this->participants($get('company_id'))),
                    Select::make('priority')->label('اولویت')->options(['normal'=>'عادی','important'=>'مهم','urgent'=>'فوری','critical'=>'بحرانی'])->required()
                        ->helperText('الزامی؛ برای مرتب‌سازی کارتابل مسئول اجرا.'),
                    DateTimePicker::make('due_at')->jalali()->label('مهلت انجام')->displayFormat('Y/m/d H:i')
                        ->helperText('هنگام صدور مستقیم الزامی؛ تاریخ شمسی و زمان تهران.'),
                    Toggle::make('confidential')->label('محرمانه')->helperText('فقط در صورت محرمانه‌بودن دستور فعال شود.')->columnSpanFull(),
                ])->columns(['default'=>1,'lg'=>2])->columnSpanFull(),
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
        $data = $this->form->getState();
        DB::transaction(function () use ($data, $issue): void {
            if ($issue && ($data['route'] ?? 'direct') === 'commission') {
                $commission = SecretariatCommission::whereKey($data['commission_id'] ?? 0)->first();
                if (! $commission) {
                    throw ValidationException::withMessages(['data.commission_id' => 'کمیسیون مقصد را انتخاب کنید.']);
                }
                $directive = app(DirectiveCreator::class)->create(Auth::user(), $data, false);
                app(CommissionAgenda::class)->queue(Auth::user(), $directive, $commission);
                return;
            }
            app(DirectiveCreator::class)->create(Auth::user(), $data, $issue);
        });
        Notification::make()->title($issue ? 'دستور صادر شد' : 'پیش‌نویس ثبت شد')->success()->send();
        $this->redirect(ManagementSecretariatDashboard::getUrl());
    }
}
