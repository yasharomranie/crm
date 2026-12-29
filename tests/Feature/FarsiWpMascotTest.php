<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class FarsiWpMascotTest extends TestCase
{
    public function test_the_shared_mascot_uses_only_the_approved_local_art_and_state(): void
    {
        $idle = Blade::render('<x-farsiwp-mascot :size="48" />');
        $thinking = Blade::render('<x-farsiwp-mascot :size="80" state="thinking" :animated="true" />');

        $this->assertStringContainsString('icons/mascot-triangle-v1.webp', $idle);
        $this->assertStringContainsString('width="48"', $idle);
        $this->assertStringContainsString('icons/mascot-triangle-thinking-v1.webp', $thinking);
        $this->assertStringContainsString('fw-mascot-thinking', $thinking);

        $this->assertSame(asset('icons/mascot-triangle-v1.webp'), (new User)->getFilamentAvatarUrl());
        $this->assertFileExists(public_path('icons/mascot-triangle-v1.webp'));
        $this->assertFileExists(public_path('icons/mascot-triangle-thinking-v1.webp'));
        foreach (['listening', 'working', 'success', 'concerned'] as $state) {
            $html = Blade::render('<x-farsiwp-mascot :state="$state" :animated="true" />', ['state' => $state]);
            $this->assertStringContainsString('icons/mascot-triangle-'.$state.'-v1.webp', $html);
            $this->assertStringContainsString('fw-mascot-'.$state, $html);
            $this->assertFileExists(public_path('icons/mascot-triangle-'.$state.'-v1.webp'));
        }
        $fallback = Blade::render('<x-farsiwp-mascot state="invalid" />');
        $this->assertStringContainsString('icons/mascot-triangle-v1.webp', $fallback);
    }

    public function test_admin_manifest_retains_identity_and_all_rebranded_icon_sizes_exist(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('/admin', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);

        foreach ($manifest['icons'] as $icon) {
            $path = public_path(ltrim(parse_url($icon['src'], PHP_URL_PATH), '/'));
            $this->assertFileExists($path);
            $size = getimagesize($path);
            $this->assertSame(explode('x', $icon['sizes']), [(string) $size[0], (string) $size[1]]);
        }

        $customer = json_decode(file_get_contents(public_path('customer-app.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('/app', $customer['scope']);
        $this->assertStringContainsString('customer-app-icon', $customer['icons'][0]['src']);
        $this->assertStringContainsString('mascot-triangle-v1.webp', file_get_contents(public_path('offline.html')));
        $this->assertStringContainsString("cache.addAll([OFFLINE_URL, '/icons/mascot-triangle-v1.webp'])", file_get_contents(public_path('sw.js')));
    }
}

