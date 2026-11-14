<?php

namespace App\Filament\Pages;

use App\Domain\License\PackageGate;
use App\Enums\PackageTier;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\LicenseSetting;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Where a developer picks the software package (برنزی / نقره‌ای / طلایی) this
 * installation has. Invisible and closed to everyone else, admins included.
 */
class LicensePackages extends Page implements HasForms
{
    use HasAccessControlledPage;
    use InteractsWithForms;

    protected string $view = 'filament.pages.license-packages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|\UnitEnum|null $navigationGroup = 'زیرساخت سازمانی';

    protected static ?string $navigationLabel = 'بسته و مجوز';

    protected static ?string $title = 'بستهٔ نرم‌افزار و مجوزها';

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public static function accessControlPermission(): string
    {
        return 'license-packages.access';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isDeveloper() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(['tier' => LicenseSetting::current()->tier->value]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Select::make('tier')
                    ->label('بستهٔ این نصب')
                    ->options(PackageTier::options())
                    ->helperText('امکان‌هایی که در بسته نباشند برای همه (حتی مدیر) بسته می‌شوند. فقط برنامه‌نویس این را می‌بیند و تغییر می‌دهد.')
                    ->required()
                    ->native(false),
            ]);
    }

    /**
     * How many modules each package opens, for the summary under the form.
     *
     * @return array<string, int>
     */
    public function moduleCounts(): array
    {
        $counts = [];

        foreach (PackageTier::cases() as $tier) {
            $counts[$tier->label()] = collect(config('license-packages.modules', []))
                ->filter(fn (string $required) => $tier->covers(PackageTier::from($required)))
                ->count();
        }

        return $counts;
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        LicenseSetting::current()->update(['tier' => $this->form->getState()['tier']]);
        app(PackageGate::class)->forget();

        Notification::make()->title('بستهٔ نصب ذخیره شد.')->success()->send();
    }
}
