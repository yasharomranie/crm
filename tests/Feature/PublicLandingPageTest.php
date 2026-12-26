<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicLandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_main_host_displays_the_landing_with_existing_login_and_public_video(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertViewIs('welcome')
            ->assertSee('یک کلمه بنویس')
            ->assertSee(url('/admin/login'))
            ->assertSee('id="fw-product-video"', false)
            ->assertSee('preload="none"', false)
            ->assertSee(asset('landing/media/farsiwp-erp-intro.mp4'))
            ->assertSee(asset('landing/media/erp-poster.webp'))
            ->assertSee(asset('landing/farsiwp.css'))
            ->assertSee(asset('landing/farsiwp.js'));

        $this->assertSame(16, substr_count($response->getContent(), 'class="fw-module" data-fw-group='));
        $this->assertFileExists(public_path('landing/media/farsiwp-erp-intro.mp4'));
        $this->assertFileExists(public_path('landing/media/erp-poster.webp'));
    }
}
