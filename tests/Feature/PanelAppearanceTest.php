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
}
