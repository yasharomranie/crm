<?php

namespace App\Domain\License;

use App\Enums\PackageTier;
use App\Models\GuestTicketReply;
use App\Models\LicenseSetting;
use Spatie\Permission\Models\Permission;
use Throwable;

/**
 * Answers one question: does the software package this installation has
 * include a given permission («bookings.view_any», «ai-assistant.access», ...)?
 * Used by Gate::before so that a feature outside the package is closed for
 * everyone except developers, whatever role a user holds.
 */
class PackageGate
{
    /**
     * Policy ability => the action suffix of the permission it checks.
     *
     * @var array<string, string>
     */
    private const POLICY_ACTIONS = [
        'viewAny' => 'view_any',
        'view' => 'view',
        'create' => 'create',
        'update' => 'update',
        'delete' => 'delete',
        'deleteAny' => 'delete_any',
        'restore' => 'update',
        'forceDelete' => 'delete',
    ];

    /** @var array{tier: PackageTier, modules: array<string, string>, actions: array<string, string>, permissions: array<string, string>}|null */
    private ?array $loaded = null;

    /** @var array<int|string, string>|null */
    private ?array $permissionNames = null;

    /** @var array<class-string, string>|null */
    private ?array $modelModules = null;

    public function currentTier(): PackageTier
    {
        return $this->setting()['tier'];
    }

    /**
     * The installation's package plus the developer's changes to what each
     * package includes, read once per request.
     *
     * @return array{tier: PackageTier, modules: array<string, string>, actions: array<string, string>, permissions: array<string, string>}
     */
    private function setting(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        try {
            $setting = LicenseSetting::current();

            $this->loaded = [
                'tier' => $setting->tier,
                'modules' => $setting->module_tiers ?? [],
                'actions' => $setting->action_tiers ?? [],
                'permissions' => $setting->permission_tiers ?? [],
            ];
        } catch (Throwable) {
            // The table or its columns do not exist yet (deploy in progress): behave like before packages.
            $this->loaded = [
                'tier' => PackageTier::from(config('license-packages.default_tier')),
                'modules' => [],
                'actions' => [],
                'permissions' => [],
            ];
        }

        return $this->loaded;
    }

    /**
     * The package every module needs right now: the developer's change if there
     * is one, otherwise the default from config/license-packages.php.
     *
     * @return array<string, PackageTier>
     */
    public function effectiveModuleTiers(): array
    {
        $tiers = [];

        foreach (array_keys(config('license-packages.modules', [])) as $module) {
            $tiers[$module] = $this->moduleTier($module);
        }

        return $tiers;
    }

    public function actionTier(string $action): ?PackageTier
    {
        $value = $this->setting()['actions'][$action] ?? config("license-packages.action_tiers.{$action}");

        return $value === null ? null : PackageTier::tryFrom($value);
    }

    private function moduleTier(string $module): PackageTier
    {
        $value = $this->setting()['modules'][$module]
            ?? config("license-packages.modules.{$module}", config('license-packages.unlisted_tier'));

        return PackageTier::tryFrom($value) ?? PackageTier::from(config('license-packages.unlisted_tier'));
    }

    /**
     * The name of a permission row, read from one lookup per request.
     */
    public function permissionName(int|string $id): ?string
    {
        $this->permissionNames ??= Permission::query()->pluck('name', 'id')->all();

        return $this->permissionNames[$id] ?? null;
    }

    public function forget(): void
    {
        $this->loaded = null;
        $this->permissionNames = null;
    }

    public function allows(string $permission): bool
    {
        return $this->currentTier()->covers($this->requiredTier($permission));
    }

    /**
     * Whether the installation's package includes a module as a whole (used
     * for public pages, the API and scheduled jobs, which have no user to ask).
     */
    public function allowsModule(string $module): bool
    {
        return $this->currentTier()->covers($this->moduleTier($module));
    }

    /**
     * The developer's exceptions for single permissions («bookings.delete»
     * needs silver although «bookings» is bronze), permission => tier.
     *
     * @return array<string, PackageTier>
     */
    public function permissionOverrides(): array
    {
        $overrides = [];

        foreach ($this->setting()['permissions'] as $permission => $value) {
            $tier = PackageTier::tryFrom($value);

            if ($tier !== null) {
                $overrides[$permission] = $tier;
            }
        }

        return $overrides;
    }

    public function requiredTier(string $permission): PackageTier
    {
        $override = $this->permissionOverrides()[$permission] ?? null;

        if ($override !== null) {
            return $override;
        }

        [$module, $action] = array_pad(explode('.', $permission, 2), 2, '');

        $required = $this->moduleTier($module);

        $actionTier = config("access-control.resources.{$module}") !== null
            ? $this->actionTier($action)
            : null;

        if ($actionTier !== null && $actionTier->rank() > $required->rank()) {
            return $actionTier;
        }

        return $required;
    }

    /**
     * Whether $permission is one of the permissions config/access-control.php defines.
     */
    public function isModulePermission(string $permission): bool
    {
        $module = explode('.', $permission, 2)[0];

        return str_contains($permission, '.')
            && (config("access-control.resources.{$module}") !== null || config("access-control.pages.{$module}") !== null);
    }

    /**
     * The module permission a Gate check stands for: either the permission
     * name itself, or the one a policy ability ("viewAny" on Booking) maps to.
     *
     * @param  array<int, mixed>  $arguments
     */
    public function permissionFor(string $ability, array $arguments): ?string
    {
        if (str_contains($ability, '.')) {
            return $this->isModulePermission($ability) ? $ability : null;
        }

        $action = self::POLICY_ACTIONS[$ability] ?? null;
        $subject = $arguments[0] ?? null;
        $class = is_object($subject) ? $subject::class : (is_string($subject) ? $subject : null);

        if ($action === null || $class === null) {
            return null;
        }

        $module = $this->modelModules()[$class] ?? null;

        return $module === null ? null : "{$module}.{$action}";
    }

    /**
     * @return array<class-string, string>
     */
    private function modelModules(): array
    {
        if ($this->modelModules === null) {
            $this->modelModules = [GuestTicketReply::class => 'guest-tickets'];

            foreach (config('access-control.resources', []) as $module => $definition) {
                $this->modelModules[$definition['model']] = $module;
            }
        }

        return $this->modelModules;
    }
}
