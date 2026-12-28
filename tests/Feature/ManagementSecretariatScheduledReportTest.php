<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatReportScheduler;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\SecretariatReportRun;
use App\Models\User;
use App\Notifications\SecretariatReportReady;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ManagementSecretariatScheduledReportTest extends TestCase
{
    use RefreshDatabase;
    public function test_schedule_is_private_due_once_and_rechecks_membership(): void
    {
        $company=Company::factory()->create();
        $user=User::factory()->create(['is_active'=>true]);
        $membership=SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>SecretariatRole::Chair,'is_active'=>true]);
        Notification::fake();
        $service=app(SecretariatReportScheduler::class);
        $schedule=$service->save($user,$company->id,['name'=>'نمونه','focus'=>'overdue','period'=>'all','frequency'=>'daily','day_of_week'=>6,'jalali_day'=>1,'time'=>'08:00','is_active'=>true]);
        $date=now()->timezone('Asia/Tehran')->setTime(8,10);
        $this->assertSame(1,$service->run($date));
        $this->assertSame(0,$service->run($date));
        Notification::assertSentToTimes($user,SecretariatReportReady::class,1);
        $this->assertSame(1,SecretariatReportRun::where('schedule_id',$schedule->id)->count());
        $this->actingAs($user)->get('/admin/management-secretariat-reports')->assertOk()->assertSee('نمونه');
        $membership->forceFill(['is_active'=>false])->save();
        $this->assertSame(0,$service->run($date->copy()->addDay()));
        $this->assertSame('revoked',SecretariatReportRun::latest('id')->firstOrFail()->status);
        Notification::assertSentToTimes($user,SecretariatReportReady::class,1);
    }
}
