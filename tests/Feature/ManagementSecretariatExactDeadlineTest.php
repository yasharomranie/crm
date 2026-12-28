<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\SecretariatAssistant;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class ManagementSecretariatExactDeadlineTest extends TestCase
{
    use RefreshDatabase;
    public function test_tomorrow_question_returns_only_visible_open_directives_due_tomorrow(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 15:00:00','Asia/Tehran'));
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $one=User::factory()->create(['is_active'=>true]);
        $two=User::factory()->create(['is_active'=>true]);
        foreach([[$chair,SecretariatRole::Chair],[$one,SecretariatRole::Executor],[$two,SecretariatRole::Executor]] as [$u,$role]){
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        foreach([[$one,'TOMORROW',1],[$one,'TODAY',0],[$one,'DAY-AFTER',2],[$two,'PRIVATE',1],[$one,'CLOSED',1]] as [$u,$title,$days]){
            $row=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$u->id,'title'=>$title,'description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->timezone('Asia/Tehran')->addDays($days)->setTime(20,0)->toDateTimeString(),'priority'=>'normal','confidential'=>true],true);
            $row->forceFill(['created_at'=>now()->subDays(10)]+($title==='CLOSED'?['status'=>'closed','closed_at'=>now()]:[]))->save();
        }
        $result=app(SecretariatAssistant::class)->evidence($one,$company->id,'فقط اون کاری که موعد تاریخش فردا به من بده');
        $this->assertSame('due_tomorrow',$result['focus']);
        $this->assertSame(1,$result['matching']);
        $this->assertSame(['TOMORROW'],$result['rows']->pluck('title')->all());
        $this->assertStringContainsString('1 دستور باز با موعد فردا',$result['summary']);
        $this->assertStringNotContainsString('در محدوده گزارش',$result['summary']);
    }
}
