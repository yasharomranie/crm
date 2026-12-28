<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\SecretariatBaleActions;
use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\ManagementDirective;
use App\Models\SecretariatBaleSetting;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagementSecretariatBaleActionTest extends TestCase
{
    use RefreshDatabase;
    public function test_proposals_are_not_writes_until_exact_user_confirms_and_no_replay(): void
    {
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $employee=User::factory()->create(['is_active'=>true]);
        foreach ([[$chair,SecretariatRole::Chair],[$employee,SecretariatRole::Executor]] as [$u,$role]) {
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        $setting=SecretariatBaleSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'token_fingerprint'=>str_repeat('a',64)]);
        $directive=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$employee->id,'title'=>'نمونه','description'=>'شرح','expected_result'=>'نتیجه','priority'=>'normal','due_at'=>now()->addDay()->toDateTimeString()],true);
        $service=app(SecretariatBaleActions::class);
        $prompt=$service->propose($employee,$setting,'/receive '.$directive->public_id);
        preg_match('/\/confirm ([a-f0-9]{24})/',$prompt,$m);
        $this->assertSame(ManagementDirectiveStatus::Issued,$directive->fresh()->status);
        $this->assertStringNotContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $this->assertStringContainsString('ثبت شد.',$service->confirm($employee,$setting,$m[1]));
        $this->assertSame(ManagementDirectiveStatus::Received,$directive->fresh()->status);
        $this->assertStringNotContainsString('ثبت شد.',$service->confirm($employee,$setting,$m[1]));
        $prompt=$service->propose($chair,$setting,'/draft عنوان|شرح دستور|خروجی');
        preg_match('/\/confirm ([a-f0-9]{24})/',$prompt,$m);
        $this->assertSame(1,ManagementDirective::count());
        $this->assertStringContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $this->assertSame(ManagementDirectiveStatus::Draft,ManagementDirective::latest('id')->firstOrFail()->status);
        $this->assertTrue(ManagementDirective::latest('id')->firstOrFail()->confidential);
    }
}
