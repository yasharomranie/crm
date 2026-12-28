<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveDashboard;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManagementSecretariatVolumeTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company,SecretariatRole $role): User
    {
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }

    /** Synthetic high-volume cohort, never real data. Assert bounded retrieval and exact scope. */
    public function test_dashboard_handles_1200_directives_with_bounded_queries_and_private_scope(): void
    {
        $company=Company::factory()->create();
        $other=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $manager=$this->member($company,SecretariatRole::InternalManager);
        $worker=$this->member($company,SecretariatRole::Executor);
        $otherChair=$this->member($other,SecretariatRole::Chair);
        $now=now();
        $rows=[];
        for($i=0;$i<1300;$i++) {
            $inside=$i<1200;
            $closed=$i%4===0;
            $rows[]=[
                'public_id'=>(string)Str::uuid(),'company_id'=>$inside?$company->id:$other->id,
                'issued_by'=>$inside?$chair->id:$otherChair->id,'assigned_to'=>$inside && $i%2===0?$worker->id:null,
                'issuer_role'=>'chair','title'=>'دستور آزمایشی '.$i,'description'=>'داده مصنوعی','expected_result'=>'نتیجه',
                'priority'=>'normal','status'=>$closed?'closed':'in_progress','confidential'=>$i%6===0,
                'progress'=>$closed?100:10,'due_at'=>$now->copy()->subDay(),'issued_at'=>$now->copy()->subDays(2),
                'closed_at'=>$closed?$now->copy()->subHours(6):null,'created_at'=>$now->copy()->subDays(2),'updated_at'=>$now,
            ];
            if(count($rows)===100){DB::table('management_directives')->insert($rows);$rows=[];}
        }
        DB::enableQueryLog();
        $started=microtime(true);
        $snap=app(DirectiveDashboard::class)->snapshot($chair,$company->id);
        $elapsed=microtime(true)-$started;
        $queries=count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();
        $this->assertSame(1200,$snap['registered']);
        $this->assertSame(900,$snap['overdue']);
        $this->assertSame(300,$snap['closed']);
        $this->assertCount(50,$snap['recent']);
        $this->assertCount(30,$snap['overdue_rows']);
        $this->assertLessThan(110,$queries,'Dashboard query count must remain bounded by aggregation');
        $this->assertSame(1000,app(DirectiveDashboard::class)->snapshot($manager,$company->id)['registered']);
        $this->assertSame(600,app(DirectiveDashboard::class)->snapshot($worker,$company->id)['registered']);
        $this->assertSame(0,app(DirectiveDashboard::class)->snapshot($chair,$other->id)['registered']);
        fwrite(STDOUT,sprintf("SECRETARIAT_VOLUME rows=1200 queries=%d seconds=%.3f\n",$queries,$elapsed));
    }
}
