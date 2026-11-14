<?php

namespace Tests\Feature;

use App\Filament\Pages\PanelAppearance;
use App\Models\PanelAppearanceSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelAppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_modern_theme_is_off_by_default(): void
    {
        $this->assertFalse(PanelAppearanceSetting::current()->use_modern_theme);
        $this->assertStringNotContainsString('panel-modern.css', view('filament.partials.modern-theme')->render());
    }

    public function test_switching_it_on_adds_the_stylesheet_and_classic_query_removes_it_again(): void
    {
        PanelAppearanceSetting::current()->update(['use_modern_theme' => true]);

        $this->assertStringContainsString('css/panel-modern.css', view('filament.partials.modern-theme')->render());

        $this->app['request']->query->set('classic', '1');

        $this->assertStringNotContainsString('panel-modern.css', view('filament.partials.modern-theme')->render());
    }

    public function test_the_stylesheet_file_exists_and_has_no_external_urls(): void
    {
        $path = public_path('css/panel-modern.css');

        $this->assertFileExists($path);
        $this->assertStringNotContainsString('http', file_get_contents($path));
    }

    public function test_the_page_saves_the_switch(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(PanelAppearance::class)
            ->fillForm(['use_modern_theme' => true])
            ->call('save');

        $this->assertTrue(PanelAppearanceSetting::current()->use_modern_theme);

        Livewire::actingAs($user)
            ->test(PanelAppearance::class)
            ->fillForm(['use_modern_theme' => false])
            ->call('save');

        $this->assertFalse(PanelAppearanceSetting::current()->use_modern_theme);
    }

    public function test_the_sidebar_options_are_on_by_default_and_can_be_switched_off(): void
    {
        $this->assertTrue(PanelAppearanceSetting::flag('sidebar_collapsible'));
        $this->assertTrue(PanelAppearanceSetting::flag('sidebar_accordion'));

        PanelAppearanceSetting::current()->update(['sidebar_collapsible' => false, 'sidebar_accordion' => false]);

        $this->assertFalse(PanelAppearanceSetting::flag('sidebar_collapsible'));
        $this->assertFalse(PanelAppearanceSetting::flag('sidebar_accordion'));
    }

    public function test_the_accordion_script_follows_the_switch_and_the_classic_escape(): void
    {
        $this->assertStringContainsString('alpine:initialized', view('filament.partials.sidebar-accordion')->render());

        PanelAppearanceSetting::current()->update(['sidebar_accordion' => false]);
        $this->assertStringNotContainsString('alpine:initialized', view('filament.partials.sidebar-accordion')->render());

        PanelAppearanceSetting::current()->update(['sidebar_accordion' => true]);
        $this->app['request']->query->set('classic', '1');
        $this->assertStringNotContainsString('alpine:initialized', view('filament.partials.sidebar-accordion')->render());
    }

    public function test_the_page_saves_the_sidebar_switches(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(PanelAppearance::class)
            ->fillForm(['sidebar_collapsible' => false, 'sidebar_accordion' => false])
            ->call('save');

        $setting = PanelAppearanceSetting::current();
        $this->assertFalse($setting->sidebar_collapsible);
        $this->assertFalse($setting->sidebar_accordion);
    }

    public function test_the_collapsed_sidebar_style_follows_the_collapsible_switch_and_the_classic_escape(): void
    {
        $this->assertStringContainsString('pm-rail', view('filament.partials.sidebar-rail')->render());
        $this->assertStringContainsString('pm-rail-flyout', view('filament.partials.sidebar-rail')->render());
        $this->assertStringContainsString('document.body.append(flyout)', view('filament.partials.sidebar-rail')->render());
        $this->assertStringContainsString('.fi-sidebar-group.pm-rail-has .fi-sidebar-group-items', view('filament.partials.sidebar-rail')->render());

        PanelAppearanceSetting::current()->update(['sidebar_collapsible' => false]);
        $this->assertStringNotContainsString('pm-rail', view('filament.partials.sidebar-rail')->render());

        PanelAppearanceSetting::current()->update(['sidebar_collapsible' => true]);
        $this->app['request']->query->set('classic', '1');
        $this->assertStringNotContainsString('pm-rail', view('filament.partials.sidebar-rail')->render());
    }

    public function test_every_sidebar_module_has_its_own_rail_icon_that_renders(): void
    {
        $groups = array_keys(\App\Console\Commands\SyncAccessControlPermissions::groupedDefinitions());

        $missing = array_values(array_diff($groups, array_keys(\App\Filament\Support\NavigationGroupIcons::ICONS)));
        $this->assertSame([], $missing, 'These modules have no rail icon in NavigationGroupIcons: '.implode(', ', $missing));

        foreach (\App\Filament\Support\NavigationGroupIcons::svgs() as $label => $svg) {
            $this->assertStringContainsString('<svg', $svg, "The rail icon of {$label} did not render");
        }
    }
}

