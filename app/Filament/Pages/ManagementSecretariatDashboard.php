<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveDashboard;
use App\Domain\ManagementSecretariat\DirectiveAccess;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Models\ManagementDirective;
use Livewire\Attributes\Locked;
use Filament\Notifications\Notification;
use App\Models\SecretariatMembership;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ManagementSecretariatDashboard extends Page
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }

    public static function accessControlPermission(): string { return 'management-secretariat-dashboard.access'; }

    protected string $view = 'filament.pages.management-secretariat-dashboard';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;
    protected static string|\UnitEnum|null $navigationGroup = 'دبیرخانه هوشمند مدیریت';
    protected static ?string $navigationLabel = 'داشبورد مدیریتی';
    protected static ?string $title = 'دبیرخانه هوشمند مدیریت';
    protected static ?int $navigationSort = 1;

    public ?int $companyFilter = null;
    #[Locked]
    public ?string $selectedPublicId = null;
    public string $note = '';
    public int $progress = 0;
    public string $newDue = '';

    public function openDirective(string $id): void
    {
        abort_unless(static::canAccess(), 403);
        $record = app(DirectiveAccess::class)->visible(Auth::user())->where('public_id', $id)->firstOrFail();
        $this->selectedPublicId = $record->public_id;
        $this->progress = min($record->progress, 99);
        $this->note = '';
        $this->newDue = '';
    }

    private function selected(): ?ManagementDirective
    {
        return $this->selectedPublicId === null ? null : app(DirectiveAccess::class)->visible(Auth::user())
            ->where('public_id', $this->selectedPublicId)->with(['issuer','assignee','supervisor','department'])->firstOrFail();
    }

    public function perform(string $action): void
    {
        abort_unless(static::canAccess(), 403);
        $directive = $this->selected();
        abort_unless($directive, 404);
        $actor = Auth::user();
        $workflow = app(DirectiveWorkflow::class);
        match ($action) {
            'receive' => $workflow->receive($actor,$directive),
            'start' => $workflow->start($actor,$directive),
            'report' => $workflow->report($actor,$directive,$this->note,$this->progress),
            'block' => $workflow->report($actor,$directive,$this->note,$this->progress,true),
            'submit' => $workflow->submit($actor,$directive,$this->note),
            'extend' => $workflow->requestExtension($actor,$directive,$this->newDue,$this->note),
            'change_due' => $workflow->changeDueDate($actor,$directive,$this->newDue,$this->note),
            'return' => $workflow->review($actor,$directive,false,$this->note),
            'close' => $workflow->review($actor,$directive,true,$this->note),
            default => abort(422),
        };
        $this->note = '';
        $this->newDue = '';
        Notification::make()->title('اقدام ثبت شد')->success()->send();
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        return $user && $user->is_active && static::moduleAccess() && SecretariatMembership::where('user_id', $user->id)->where('is_active', true)->exists();
    }

    public function companies(): array
    {
        abort_unless(static::canAccess(), 403);
        return SecretariatMembership::where('user_id', Auth::id())->where('is_active', true)->with('company')->get()
            ->mapWithKeys(fn ($member) => [$member->company_id => $member->company->name])->all();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        return ['snapshot' => app(DirectiveDashboard::class)->snapshot(Auth::user(), $this->companyFilter), 'selected' => $this->selected()];
    }
}
