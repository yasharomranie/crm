<?php

namespace Tests\Feature;

use App\Domain\License\PackageGate;
use App\Enums\PackageTier;
use App\Models\LicenseSetting;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The software package also closes what has no signed-in staff user to ask:
 * public pages, the API and scheduled jobs.
 */
class PackageRoutesTest extends TestCase
{
    use RefreshDatabase;

    private function setTier(PackageTier $tier): void
    {
        LicenseSetting::current()->update(['tier' => $tier]);
        app(PackageGate::class)->forget();
    }

    public function test_the_customer_app_is_closed_when_the_package_does_not_include_it(): void
    {
        $this->setTier(PackageTier::Bronze);
        $this->get('/app')->assertNotFound();
        $this->get('/app/auth/login')->assertNotFound();

        $this->setTier(PackageTier::Silver);
        $this->assertNotSame(404, $this->get('/app')->getStatusCode());
    }

    public function test_a_signed_in_developer_still_reaches_a_closed_page(): void
    {
        $developer = User::factory()->create();
        $developer->assignRole(Role::findOrCreate('developer', 'web'));

        $this->setTier(PackageTier::Bronze);

        $this->assertNotSame(404, $this->actingAs($developer)->get('/app')->getStatusCode());
    }

    public function test_the_external_api_answers_403_outside_the_package(): void
    {
        $this->setTier(PackageTier::Bronze);
        $this->getJson('/api/v1/external/products')->assertForbidden();

        $this->setTier(PackageTier::Gold);
        $this->assertNotSame(403, $this->getJson('/api/v1/external/products')->getStatusCode());
    }

    public function test_the_public_trip_and_lead_pages_follow_their_modules(): void
    {
        $this->setTier(PackageTier::Bronze);

        $this->get('/trip/anything')->assertNotFound();
        $this->get('/lead/anything')->assertNotFound();
    }

    public function test_scheduled_jobs_of_modules_outside_the_package_do_not_run(): void
    {
        $this->app->make(Kernel::class)->bootstrap();

        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => $event->description === 'seo:sync-search-console');
        $this->assertNotNull($event);

        $this->setTier(PackageTier::Gold);
        $this->assertTrue($event->filtersPass($this->app));

        $this->setTier(PackageTier::Bronze);
        $this->assertFalse($event->filtersPass($this->app));
    }

    public function test_a_core_scheduled_job_runs_in_every_package(): void
    {
        $this->app->make(Kernel::class)->bootstrap();

        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => $event->description === 'booking-release-expired-holds');
        $this->assertNotNull($event);

        $this->setTier(PackageTier::Bronze);
        $this->assertTrue($event->filtersPass($this->app));
    }
}
