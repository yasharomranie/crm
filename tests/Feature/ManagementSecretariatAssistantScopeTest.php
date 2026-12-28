<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\SecretariatAssistant;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\Department;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagementSecretariatAssistantScopeTest extends TestCase
{
    use RefreshDatabase;
    public function test_natural_department_name_and_explicit_scope_only_use_visible_records(): void
    {
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $user=User::factory()->create(['is_active'=>true]);
        $other=User::factory()->create(['is_active'=>true]);
        foreach([[$chair,SecretariatRole::Chair],[$user,SecretariatRole::Executor],[$other,SecretariatRole::Executor]] as [$u,$role]){
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        $tech=Department::factory()->create(['company_id'=>$company->id,'name'=>'واحد فنی نمونه']);
        $admin=Department::factory()->create(['company_id'=>$company->id,'name'=>'واحد اداری نمونه']);
        $private=Department::factory()->create(['company_id'=>$company->id,'name'=>'واحد محرمانه نمونه']);
        foreach([[$tech,$user,'VISIBLE-TECH'],[$admin,$user,'VISIBLE-ADMIN'],[$private,$other,'PRIVATE-DEPARTMENT']] as [$dep,$u,$title]){
            app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'department_id'=>$dep->id,'assigned_to'=>$u->id,'title'=>$title,'description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'critical','confidential'=>true],true);
        }
        $assistant=app(SecretariatAssistant::class);
        $report=$assistant->evidence($user,$company->id,'واحد فنی نمونه چه موارد بحرانی دارد؟');
        $this->assertSame(1,$report['metrics']['critical']);
        $this->assertSame(['VISIBLE-TECH'],$report['rows']->pluck('title')->all());
        $this->assertTrue($report['scopeFiltered']);
        $this->assertArrayNotHasKey($private->id,$assistant->choices($user,$company->id)['department']);
        try {$assistant->evidence($user,$company->id,'گزارش',['department'=>$private->id]);$this->fail('hidden filter must fail');}
        catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }
}
