<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatBaleActions;
use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\FormTemplate;
use App\Models\ManagementDirective;
use App\Models\SecretariatAgendaEntry;
use App\Models\SecretariatBaleSetting;
use App\Models\SecretariatCommission;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagementSecretariatBaleIssueTest extends TestCase
{
    use RefreshDatabase;
    public function test_direct_and_commission_issue_require_exact_confirmation_and_scope(): void
    {
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $worker=User::factory()->create(['is_active'=>true]);
        $outsider=User::factory()->create(['is_active'=>true]);
        foreach([[$chair,SecretariatRole::Chair],[$worker,SecretariatRole::Executor]] as [$u,$role]){
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        $setting=SecretariatBaleSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'token_fingerprint'=>str_repeat('a',64)]);
        $template=FormTemplate::factory()->create(['is_active'=>true,'workflow_definition_id'=>null]);
        $commission=SecretariatCommission::forceCreate(['company_id'=>$company->id,'form_template_id'=>$template->id,'name'=>'کمیسیون نمونه','is_active'=>true]);
        $due=Jalalian::fromCarbon(now()->addDay())->format('Y/m/d H:i');
        $service=app(SecretariatBaleActions::class);
        $preview=$service->propose($chair,$setting,'/issue '.$worker->id.' '.$due.'|عنوان|شرح|خروجی');
        preg_match('/\/confirm ([a-f0-9]{24})/',$preview,$m);
        $this->assertSame(0,ManagementDirective::count());
        $this->assertStringContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $record=ManagementDirective::sole();
        $this->assertSame(ManagementDirectiveStatus::Issued,$record->status);
        $this->assertSame($worker->id,$record->assigned_to);
        $this->assertTrue($record->confidential);
        $this->assertStringNotContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $preview=$service->propose($chair,$setting,'/refer '.$commission->id.'|عنوان کمیسیونی|شرح|خروجی');
        preg_match('/\/confirm ([a-f0-9]{24})/',$preview,$m);
        $this->assertSame(0,SecretariatAgendaEntry::count());
        $this->assertStringContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $this->assertSame(ManagementDirectiveStatus::AwaitingCommission,ManagementDirective::latest('id')->firstOrFail()->status);
        $this->assertSame($commission->id,SecretariatAgendaEntry::sole()->commission_id);
        try {$service->propose($chair,$setting,'/issue '.$outsider->id.' '.$due.'|عنوان|شرح|خروجی');$this->fail('Cross-company user must be rejected');}
        catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }
}
