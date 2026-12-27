<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\DirectiveDashboard;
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
        return ['snapshot' => app(DirectiveDashboard::class)->snapshot(Auth::user(), $this->companyFilter)];
    }
}
