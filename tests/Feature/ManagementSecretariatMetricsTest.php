<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveDashboard;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ManagementSecretariatMetricsTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $company,SecretariatRole $role): User
    {
        $u=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        return $u;
    }
    public function test_duration_denominators_and_blockers_are_scoped(): void
    {
        $now=Carbon::parse('2026-12-27 08:00:00','Asia/Tehran');
        $this->travelTo($now);
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $one=$this->member($company,SecretariatRole::Executor);
        $two=$this->member($company,SecretariatRole::Executor);
        $creator=app(DirectiveCreator::class);$flow=app(DirectiveWorkflow::class);
        $make=fn($user,$title)=>$creator->create($chair,['company_id'=>$company->id,'assigned_to'=>$user->id,'title'=>$title,'description'=>'شرح','expected_result'=>'نتیجه','due_at'=>$now->copy()->addHours(2)->toDateTimeString(),'priority'=>'normal','confidential'=>true],true);
        $a=$make($one,'نمونه بسته');$b=$make($one,'نمونه مانع');$c=$make($two,'محرمانه دیگر');
        foreach ([[$one,$a],[$one,$b],[$two,$c]] as [$u,$d]) {$flow->receive($u,$d);$flow->start($u,$d);}
        $this->travelTo($now->copy()->addHour());
        $a=$flow->submit($one,$a,'گزارش');
        $flow->report($one,$b,'مانع نمونه مجاز',20,true);
        $flow->report($two,$c,'مانع محرمانه دیگر',20,true);
        $this->travelTo($now->copy()->addHours(3));
        $flow->review($chair,$a,true,'تأیید');
        $snap=app(DirectiveDashboard::class)->snapshot($one,$company->id);
        $this->assertSame(2,$snap['registered']);
        $this->assertSame(1,$snap['blocked']);
        $this->assertSame(['n'=>1,'hours'=>3.0],$snap['completion_hours']);
        $this->assertSame(['n'=>1,'hours'=>1.0],$snap['delay_hours']);
        $this->assertSame(['n'=>1,'hours'=>2.0],$snap['review_hours']);
        $this->assertSame(['مانع نمونه مجاز'],$snap['latest_blockers']->pluck('note')->all());
        $this->assertCount(7,$snap['trend']);
        $this->travelBack();
    }
}
