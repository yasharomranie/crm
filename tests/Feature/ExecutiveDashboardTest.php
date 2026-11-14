<?php

namespace Tests\Feature;

use App\Domain\Dashboard\ExecutiveSnapshot;
use App\Domain\License\PackageGate;
use App\Enums\PackageTier;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\ExecutiveDashboardWidget;
use App\Models\LicenseSetting;
use App\Models\PanelAppearanceSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<string>
     */
    private function kpiKeys(User $user): array
    {
        return array_column(app(ExecutiveSnapshot::class)->forUser($user)['kpis'], 'key');
    }

    public function test_a_user_who_sees_everything_gets_every_key_figure_and_chart(): void
    {
        $snapshot = app(ExecutiveSnapshot::class)->forUser(User::factory()->create());

        $this->assertSame(['occupancy', 'revenue', 'pipeline', 'approvals', 'tasks', 'attendance'], array_column($snapshot['kpis'], 'key'));
        $this->assertNotNull($snapshot['occupancy']);
        $this->assertCount(14, $snapshot['revenue']['values']);
        $this->assertNotEmpty($snapshot['bookings']['items']);
        $this->assertCount(4, $snapshot['pipeline']['items']);
        $this->assertStringContainsString('بخیر', $snapshot['greeting']);
    }

    public function test_a_role_without_module_permissions_sees_no_section(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('nobody', 'web'));

        $snapshot = app(ExecutiveSnapshot::class)->forUser($user);

        $this->assertSame([], $snapshot['kpis']);
        $this->assertNull($snapshot['occupancy']);
        $this->assertNull($snapshot['revenue']);
        $this->assertNull($snapshot['pipeline']);
    }

    public function test_sections_of_modules_outside_the_package_are_left_out_even_for_an_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));

        LicenseSetting::current()->update(['tier' => PackageTier::Bronze]);
        app(PackageGate::class)->forget();

        $keys = $this->kpiKeys($admin);

        $this->assertContains('tasks', $keys);
        $this->assertNotContains('approvals', $keys);
    }

    public function test_the_widget_renders_the_figures_and_follows_the_switch(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->assertTrue(ExecutiveDashboardWidget::canView());

        Livewire::actingAs($user)
            ->test(ExecutiveDashboardWidget::class)
            ->assertSee('نرخ اشغال امروز')
            ->assertSee('روند درآمد اقامتی')
            ->call('refreshSnapshot')
            ->assertDispatched('executive-dashboard-updated');

        PanelAppearanceSetting::current()->update(['modern_dashboard' => false]);

        $this->assertFalse(ExecutiveDashboardWidget::canView());
    }

    public function test_the_dashboard_swaps_the_old_stat_row_and_charts_for_the_new_one_only_while_switched_on(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->assertSeeLivewire(ExecutiveDashboardWidget::class)
            ->assertDontSeeLivewire(\App\Filament\Widgets\GanjnamehStatsOverview::class);

        PanelAppearanceSetting::current()->update(['modern_dashboard' => false]);

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->assertDontSeeLivewire(ExecutiveDashboardWidget::class)
            ->assertSeeLivewire(\App\Filament\Widgets\GanjnamehStatsOverview::class);
    }

    public function test_the_charting_library_is_served_from_this_site_not_a_cdn(): void
    {
        $this->assertFileExists(public_path('vendor/echarts/echarts.min.js'));
        $this->assertFileExists(public_path('vendor/echarts/LICENSE'));

        $view = (string) file_get_contents(resource_path('views/filament/widgets/executive-dashboard.blade.php'));

        $this->assertStringContainsString("asset('vendor/echarts/echarts.min.js')", $view);
        $this->assertStringNotContainsString('https://', $view);
        $this->assertStringNotContainsString('cdn', strtolower($view));
    }
}
