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

    private ?PackageTier $tier = null;

    /** @var array<int|string, string>|null */
    private ?array $permissionNames = null;

    /** @var array<class-string, string>|null */
    private ?array $modelModules = null;

    public function currentTier(): PackageTier
    {
        if ($this->tier !== null) {
            return $this->tier;
        }

        try {
            $this->tier = LicenseSetting::current()->tier;
        } catch (Throwable) {
            // The table does not exist yet (deploy in progress): behave like before packages.
            $this->tier = PackageTier::from(config('license-packages.default_tier'));
        }

        return $this->tier;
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
        $this->tier = null;
        $this->permissionNames = null;
    }

    public function allows(string $permission): bool
    {
        return $this->currentTier()->covers($this->requiredTier($permission));
    }

    public function requiredTier(string $permission): PackageTier
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, '');

        $required = PackageTier::from(config("license-packages.modules.{$module}", config('license-packages.unlisted_tier')));

        $actionTier = config("access-control.resources.{$module}") !== null
            ? config("license-packages.action_tiers.{$action}")
            : null;

        if ($actionTier !== null && PackageTier::from($actionTier)->rank() > $required->rank()) {
            return PackageTier::from($actionTier);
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
