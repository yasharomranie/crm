<?php

namespace App\Filament\Pages;

use App\Console\Commands\SyncAccessControlPermissions;
use App\Domain\License\PackageGate;
use App\Enums\PackageTier;
use App\Filament\Pages\Concerns\HasAccessControlledPage;
use App\Models\LicenseSetting;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Where a developer picks the software package (برنزی / نقره‌ای / طلایی) this
 * installation has and decides which modules (and, as exceptions, which single
 * permissions) each package includes. Invisible and closed to everyone else, admins included.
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
        $this->fillFormFromSetting();
    }

    protected function fillFormFromSetting(): void
    {
        app(PackageGate::class)->forget();

        $gate = app(PackageGate::class);
        $tiers = [];

        foreach (SyncAccessControlPermissions::groupedDefinitions() as $modules) {
            foreach (array_keys($modules) as $module) {
                $tiers[$module] = ($gate->effectiveModuleTiers()[$module] ?? PackageTier::Gold)->value;
            }
        }

        $this->form->fill([
            'tier' => $gate->currentTier()->value,
            'delete_any_tier' => ($gate->actionTier('delete_any') ?? PackageTier::Bronze)->value,
            'tiers' => $tiers,
            'exceptions' => collect($gate->permissionOverrides())
                ->map(fn (PackageTier $tier, string $permission) => ['permission' => $permission, 'tier' => $tier->value])
                ->values()
                ->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('بستهٔ این نصب')
                    ->components([
                        Select::make('tier')
                            ->label('بستهٔ این نصب')
                            ->options(PackageTier::options())
                            ->helperText('امکان‌هایی که در بسته نباشند برای همه (حتی مدیر) بسته می‌شوند. فقط برنامه‌نویس این را می‌بیند و تغییر می‌دهد.')
                            ->required()
                            ->native(false),
                        Select::make('delete_any_tier')
                            ->label('حذف گروهی از کدام بسته به بالا باز باشد؟')
                            ->options(PackageTier::options())
                            ->required()
                            ->native(false),
                    ])
                    ->columns(2),
                Section::make('محتوای هر بسته')
                    ->description('برای هر ماژول مشخص کنید از کدام بسته به بالا باز شود. مثلاً «نقره‌ای» یعنی بستهٔ نقره‌ای و طلایی آن را دارند و برنزی ندارد.')
                    ->components(
                        collect(SyncAccessControlPermissions::groupedDefinitions())
                            ->map(fn (array $modules, string $group) => Section::make($group)
                                ->collapsible()
                                ->collapsed()
                                ->columns(2)
                                ->components(
                                    collect($modules)
                                        ->map(fn (array $module, string $slug) => Select::make("tiers.{$slug}")
                                            ->label($module['label'])
                                            ->options(PackageTier::options())
                                            ->required()
                                            ->native(false))
                                        ->values()
                                        ->all(),
                                ))
                            ->values()
                            ->all(),
                    ),
                Section::make('استثناهای مجوز')
                    ->description('برای یک مجوز مشخص، بسته‌ای متفاوت از بستهٔ ماژولش تعیین کنید. مثلاً ماژول «رزروها» برنزی است ولی «حذف» فقط از نقره‌ای به بالا. استثنا از تنظیم ماژول و قانون حذف گروهی قوی‌تر است.')
                    ->collapsible()
                    ->components([
                        Repeater::make('exceptions')
                            ->hiddenLabel()
                            ->addActionLabel('افزودن استثنا')
                            ->defaultItems(0)
                            ->schema([
                                Select::make('permission')
                                    ->label('مجوز')
                                    ->options(fn () => static::permissionOptions())
                                    ->searchable()
                                    ->required()
                                    ->native(false)
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                Select::make('tier')
                                    ->label('از کدام بسته به بالا باز باشد')
                                    ->options(PackageTier::options())
                                    ->required()
                                    ->native(false),
                            ])
                            ->columns(2),
                    ]),
            ]);
    }

    /**
     * Every permission the role screen knows, labelled «group ← module ← action».
     *
     * @return array<string, string>
     */
    protected static function permissionOptions(): array
    {
        $options = [];

        foreach (SyncAccessControlPermissions::groupedDefinitions() as $group => $modules) {
            foreach ($modules as $module) {
                foreach ($module['permissions'] as $permission => $label) {
                    $options[$permission] = "{$group} ← {$module['label']} ← {$label}";
                }
            }
        }

        return $options;
    }

    /**
     * How many modules each package opens right now, for the summary.
     *
     * @return array<string, int>
     */
    public function moduleCounts(): array
    {
        $effective = app(PackageGate::class)->effectiveModuleTiers();
        $counts = [];

        foreach (PackageTier::cases() as $tier) {
            $counts[$tier->label()] = collect($effective)
                ->filter(fn (PackageTier $required) => $tier->covers($required))
                ->count();
        }

        return $counts;
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();

        // Only what differs from config/license-packages.php is stored, so a
        // later change to the defaults still reaches modules nobody touched.
        $moduleOverrides = [];

        foreach ($state['tiers'] ?? [] as $module => $tier) {
            if (PackageTier::tryFrom($tier) !== null && $tier !== config("license-packages.modules.{$module}")) {
                $moduleOverrides[$module] = $tier;
            }
        }

        $actionOverrides = $state['delete_any_tier'] !== config('license-packages.action_tiers.delete_any', PackageTier::Bronze->value)
            ? ['delete_any' => $state['delete_any_tier']]
            : [];

        $permissionOverrides = [];

        foreach ($state['exceptions'] ?? [] as $row) {
            if (filled($row['permission'] ?? null) && PackageTier::tryFrom($row['tier'] ?? '') !== null) {
                $permissionOverrides[$row['permission']] = $row['tier'];
            }
        }

        LicenseSetting::current()->update([
            'tier' => $state['tier'],
            'permission_tiers' => $permissionOverrides ?: null,
            'module_tiers' => $moduleOverrides ?: null,
            'action_tiers' => $actionOverrides ?: null,
        ]);

        $this->fillFormFromSetting();

        Notification::make()->title('بسته و محتوای بسته‌ها ذخیره شد.')->success()->send();
    }

    public function resetToDefaults(): void
    {
        abort_unless(static::canAccess(), 403);

        LicenseSetting::current()->update(['module_tiers' => null, 'action_tiers' => null, 'permission_tiers' => null]);

        $this->fillFormFromSetting();

        Notification::make()->title('محتوای بسته‌ها به پیش‌فرض برگشت.')->success()->send();
    }
}
