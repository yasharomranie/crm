<?php

namespace Tests\Feature;

use App\Console\Commands\SyncAccessControlPermissions;
use App\Domain\License\PackageGate;
use App\Enums\PackageTier;
use App\Filament\Pages\LicensePackages;
use App\Filament\Resources\Roles\Pages\ManageRoles;
use App\Models\Booking;
use App\Models\LicenseSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PackageTiersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('access-control:sync');
    }

    private function setTier(PackageTier $tier): void
    {
        LicenseSetting::current()->update(['tier' => $tier]);
        app(PackageGate::class)->forget();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }

    public function test_every_access_module_has_an_explicit_package_tier(): void
    {
        $modules = array_merge(
            array_keys(config('access-control.resources')),
            array_keys(config('access-control.pages')),
        );

        $missing = array_values(array_diff($modules, array_keys(config('license-packages.modules'))));

        $this->assertSame([], $missing, 'These modules have no tier in config/license-packages.php: '.implode(', ', $missing));

        foreach (config('license-packages.modules') as $module => $tier) {
            $this->assertNotNull(PackageTier::tryFrom($tier), "{$module} has an unknown tier");
        }
    }

    public function test_a_fresh_installation_has_the_full_package(): void
    {
        $this->assertSame(PackageTier::Gold, LicenseSetting::current()->tier);
        $this->assertTrue(app(PackageGate::class)->allows('ai-assistant.access'));
    }

    public function test_higher_packages_include_the_lower_ones(): void
    {
        $this->assertTrue(PackageTier::Gold->covers(PackageTier::Bronze));
        $this->assertTrue(PackageTier::Silver->covers(PackageTier::Silver));
        $this->assertFalse(PackageTier::Bronze->covers(PackageTier::Silver));
    }

    public function test_bronze_opens_the_core_but_not_silver_or_gold_features(): void
    {
        $this->setTier(PackageTier::Bronze);
        $gate = app(PackageGate::class);

        $this->assertTrue($gate->allows('bookings.view_any'));
        $this->assertTrue($gate->allows('bookings.create'));
        $this->assertFalse($gate->allows('hotel-reports.access'));
        $this->assertFalse($gate->allows('ai-assistant.access'));
    }

    public function test_an_action_can_need_a_higher_package_than_its_module(): void
    {
        $this->setTier(PackageTier::Bronze);

        $this->assertTrue(app(PackageGate::class)->allows('bookings.delete'));
        $this->assertFalse(app(PackageGate::class)->allows('bookings.delete_any'));

        $this->setTier(PackageTier::Silver);

        $this->assertTrue(app(PackageGate::class)->allows('bookings.delete_any'));
    }

    public function test_an_admin_is_blocked_from_a_feature_outside_the_package(): void
    {
        $admin = $this->userWithRole('admin');

        $this->setTier(PackageTier::Gold);
        $this->assertTrue($admin->can('ai-assistant.access'));

        $this->setTier(PackageTier::Bronze);
        $this->assertFalse($admin->can('ai-assistant.access'));
        $this->assertTrue($admin->can('bookings.view_any'));
    }

    public function test_the_package_also_closes_policy_checks_on_models(): void
    {
        $admin = $this->userWithRole('admin');

        $this->setTier(PackageTier::Bronze);
        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', Booking::class));
        $this->assertFalse(Gate::forUser($admin)->allows('deleteAny', Booking::class));

        $this->setTier(PackageTier::Silver);
        $this->assertTrue(Gate::forUser($admin)->allows('deleteAny', Booking::class));
    }

    public function test_a_role_permission_above_the_package_stops_working(): void
    {
        $user = $this->userWithRole('reception');
        Role::findByName('reception', 'web')->givePermissionTo(['ai-assistant.access', 'bookings.view_any']);

        $this->setTier(PackageTier::Bronze);

        $this->assertFalse($user->can('ai-assistant.access'));
        $this->assertTrue($user->can('bookings.view_any'));
    }

    public function test_a_developer_ignores_the_package(): void
    {
        $developer = $this->userWithRole('developer');

        $this->setTier(PackageTier::Bronze);

        $this->assertTrue($developer->can('ai-assistant.access'));
        $this->assertTrue(Gate::forUser($developer)->allows('deleteAny', Booking::class));
    }

    public function test_only_a_developer_can_open_the_package_page_and_change_the_package(): void
    {
        $admin = $this->userWithRole('admin');
        $developer = $this->userWithRole('developer');

        $this->actingAs($admin);
        $this->assertFalse(LicensePackages::canAccess());

        $this->actingAs($developer);
        $this->assertTrue(LicensePackages::canAccess());

        Livewire::actingAs($developer)
            ->test(LicensePackages::class)
            ->fillForm(['tier' => 'silver'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(PackageTier::Silver, LicenseSetting::current()->tier);
    }

    public function test_the_package_page_is_not_offered_on_the_role_screen(): void
    {
        $modules = collect(SyncAccessControlPermissions::groupedDefinitions())->flatMap(fn (array $group) => array_keys($group));

        $this->assertFalse($modules->contains('license-packages'));
        $this->assertTrue(Permission::where('name', 'license-packages.access')->exists());
    }

    public function test_the_role_screen_opens_with_a_package_lower_than_gold(): void
    {
        $this->setTier(PackageTier::Bronze);

        Livewire::actingAs($this->userWithRole('admin'))
            ->test(ManageRoles::class)
            ->assertSuccessful();
    }

    public function test_a_developer_change_to_a_module_overrides_the_default_tier(): void
    {
        $this->setTier(PackageTier::Bronze);
        $this->assertFalse(app(PackageGate::class)->allows('hotel-reports.access'));

        LicenseSetting::current()->update(['module_tiers' => ['hotel-reports' => 'bronze']]);
        app(PackageGate::class)->forget();

        $this->assertTrue(app(PackageGate::class)->allows('hotel-reports.access'));
        $this->assertSame(PackageTier::Bronze, app(PackageGate::class)->effectiveModuleTiers()['hotel-reports']);
        $this->assertSame(PackageTier::Gold, app(PackageGate::class)->effectiveModuleTiers()['ai-assistant']);
    }

    public function test_a_developer_change_to_the_bulk_delete_tier_is_used(): void
    {
        $this->setTier(PackageTier::Bronze);
        $this->assertFalse(app(PackageGate::class)->allows('bookings.delete_any'));

        LicenseSetting::current()->update(['action_tiers' => ['delete_any' => 'bronze']]);
        app(PackageGate::class)->forget();

        $this->assertTrue(app(PackageGate::class)->allows('bookings.delete_any'));
    }

    public function test_the_page_stores_only_what_differs_from_the_defaults_and_can_reset(): void
    {
        $developer = $this->userWithRole('developer');

        Livewire::actingAs($developer)
            ->test(LicensePackages::class)
            ->fillForm(['tiers' => ['hotel-reports' => 'bronze', 'ai-assistants-hub' => 'silver']])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting = LicenseSetting::current();
        $this->assertSame(['hotel-reports' => 'bronze', 'ai-assistants-hub' => 'silver'], $setting->module_tiers);
        $this->assertNull($setting->action_tiers);

        Livewire::actingAs($developer)
            ->test(LicensePackages::class)
            ->call('resetToDefaults');

        $this->assertNull(LicenseSetting::current()->module_tiers);
    }

    public function test_the_role_screen_lock_follows_the_developers_changes(): void
    {
        $this->setTier(PackageTier::Bronze);
        LicenseSetting::current()->update(['module_tiers' => ['hotel-reports' => 'bronze']]);
        app(PackageGate::class)->forget();

        $gate = app(PackageGate::class);

        $this->assertTrue($gate->allows('hotel-reports.access'));
        $this->assertSame('silver', $gate->requiredTier('guest-feedback.view_any')->value);
    }

    public function test_a_single_permission_can_need_a_higher_package_than_its_module(): void
    {
        $this->setTier(PackageTier::Bronze);
        $this->assertTrue(app(PackageGate::class)->allows('bookings.delete'));

        LicenseSetting::current()->update(['permission_tiers' => ['bookings.delete' => 'silver']]);
        app(PackageGate::class)->forget();

        $gate = app(PackageGate::class);
        $this->assertFalse($gate->allows('bookings.delete'));
        $this->assertTrue($gate->allows('bookings.view_any'));
        $this->assertSame(PackageTier::Silver, $gate->requiredTier('bookings.delete'));
    }

    public function test_a_single_permission_can_be_opened_below_its_module_and_beats_the_bulk_delete_rule(): void
    {
        $this->setTier(PackageTier::Bronze);

        LicenseSetting::current()->update(['permission_tiers' => ['hotel-reports.access' => 'bronze', 'bookings.delete_any' => 'bronze']]);
        app(PackageGate::class)->forget();

        $gate = app(PackageGate::class);
        $this->assertTrue($gate->allows('hotel-reports.access'));
        $this->assertTrue($gate->allows('bookings.delete_any'));
        $this->assertFalse($gate->allows('guest-feedback.view_any'));
    }

    public function test_an_admin_is_blocked_by_a_permission_exception_in_the_gate(): void
    {
        $admin = $this->userWithRole('admin');
        $this->setTier(PackageTier::Bronze);
        $this->assertTrue(Gate::forUser($admin)->allows('delete', Booking::factory()->make()));

        LicenseSetting::current()->update(['permission_tiers' => ['bookings.delete' => 'silver']]);
        app(PackageGate::class)->forget();

        $this->assertFalse(Gate::forUser($admin)->allows('delete', Booking::factory()->make()));
    }

    public function test_the_page_stores_permission_exceptions_and_reset_clears_them(): void
    {
        $developer = $this->userWithRole('developer');

        Livewire::actingAs($developer)
            ->test(LicensePackages::class)
            ->fillForm(['exceptions' => [['permission' => 'bookings.delete', 'tier' => 'silver']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['bookings.delete' => 'silver'], LicenseSetting::current()->permission_tiers);

        Livewire::actingAs($developer)
            ->test(LicensePackages::class)
            ->call('resetToDefaults');

        $this->assertNull(LicenseSetting::current()->permission_tiers);
    }
}

