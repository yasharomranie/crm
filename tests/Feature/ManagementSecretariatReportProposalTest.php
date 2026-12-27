<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatReportProposals;
use App\Domain\ManagementSecretariat\SecretariatReportScheduler;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\SecretariatReportSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagementSecretariatReportProposalTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $company,SecretariatRole $role): User
    {
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }
    public function test_proposal_requires_personal_acceptance_and_never_grants_external_consent(): void
    {
        Notification::fake();
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $manager=$this->member($company,SecretariatRole::InternalManager);
        $outsider=$this->member(Company::factory()->create(),SecretariatRole::Chair);
        $service=app(SecretariatReportProposals::class);
        $input=['name'=>'گزارش آزمایشی گیرنده','focus'=>'overdue','period'=>'all','frequency'=>'daily','day_of_week'=>6,'jalali_day'=>1,'time'=>'08:00','is_active'=>true,'bale_enabled'=>true,'include_ai'=>true,'assignee_id'=>$chair->id];
        $this->assertArrayHasKey($manager->id,$service->recipients($chair,$company->id));
        $this->assertArrayNotHasKey($outsider->id,$service->recipients($chair,$company->id));
        $proposal=$service->propose($chair,$company->id,$manager->id,$input);
        $this->assertFalse($proposal->payload['bale_enabled']);
        $this->assertArrayNotHasKey('assignee_id',$proposal->payload);
        $this->assertSame(0,SecretariatReportSchedule::count());
        Notification::assertNothingSent();
        $this->actingAs($manager)->get('/admin/management-secretariat-reports')->assertOk()->assertSee('گزارش آزمایشی گیرنده');
        $this->actingAs($outsider)->get('/admin/management-secretariat-reports')->assertOk()->assertDontSee('گزارش آزمایشی گیرنده');
        try { $service->resolve($chair,$proposal->id,true); $this->fail('Other account accepted proposal'); }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {}
        $accepted=$service->resolve($manager,$proposal->id,true);
        $schedule=SecretariatReportSchedule::findOrFail($accepted->schedule_id);
        $this->assertSame('accepted',$accepted->state);
        $this->assertEquals($manager->id,$schedule->user_id);
        $this->assertTrue($schedule->is_active);
        $this->assertFalse($schedule->bale_enabled);
        $this->assertFalse($schedule->include_ai);
        try { $service->resolve($manager,$proposal->id,true); $this->fail('Replay accepted'); }
        catch (HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        $this->assertSame(1,SecretariatReportSchedule::count());
        $second=$service->propose($chair,$company->id,$manager->id,$input);
        SecretariatMembership::where('user_id',$chair->id)->update(['is_active'=>false]);
        try { $service->resolve($manager,$second->id,true); $this->fail('Revoked proposer accepted'); }
        catch (HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        $this->assertSame('declined',$service->resolve($manager,$second->id,false)->state);
        $this->assertSame(1,SecretariatReportSchedule::count());
    }
}
