<?php

namespace App\Filament\Pages;

use App\Domain\ManagementSecretariat\SecretariatTraining;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ManagementSecretariatTraining extends Page
{
    use HasAccessControlledPage { canAccess as private moduleAccess; }
    protected string $view='filament.pages.management-secretariat-training';
    protected static string|BackedEnum|null $navigationIcon=Heroicon::OutlinedPlayCircle;
    protected static string|\UnitEnum|null $navigationGroup='دبیرخانه هوشمند مدیریت';
    protected static ?string $navigationLabel='آموزش تصویری';
    protected static ?string $title='مرکز آموزش ویدیویی دبیرخانه';
    protected static ?int $navigationSort=98;

    public static function accessControlPermission(): string { return 'management-secretariat-training.access'; }
    public static function canAccess(): bool
    {
        $user=Auth::user();
        return (bool)($user?->is_active && static::moduleAccess() && count(SecretariatTraining::available($user))>0);
    }
    protected function getViewData(): array
    {
        abort_unless(static::canAccess(),403);
        return ['lessons'=>SecretariatTraining::available(Auth::user())];
    }
}
