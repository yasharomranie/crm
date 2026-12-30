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

    public function test_bale_manager_decision_commands_are_role_scoped_confirmed_and_hide_content(): void
    {
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $employee=User::factory()->create(['is_active'=>true]);
        $manager=User::factory()->create(['is_active'=>true]);
        foreach([[$chair,SecretariatRole::Chair],[$employee,SecretariatRole::Executor],[$manager,SecretariatRole::InternalManager]] as [$u,$role]){
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        $setting=SecretariatBaleSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'token_fingerprint'=>str_repeat('a',64)]);
        $record=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$employee->id,'title'=>'محتوای محرمانه آزمایشی','description'=>'شرح','expected_result'=>'نتیجه','priority'=>'normal','due_at'=>now()->addDay()->toDateTimeString(),'confidential'=>true],true);
        $flow=app(\App\Domain\ManagementSecretariat\DirectiveWorkflow::class);$service=app(SecretariatBaleActions::class);
        $flow->receive($employee,$record);$flow->start($employee,$record);$flow->submit($employee,$record,'نتیجه');
        $this->assertStringContainsString($record->public_id,$service->decisions($chair,$setting));
        $this->assertStringNotContainsString('محتوای محرمانه آزمایشی',$service->decisions($chair,$setting));
        $this->assertNull($service->propose($employee,$setting,'/approve '.$record->public_id.' تایید'));
        $this->assertNull($service->propose($manager,$setting,'/approve '.$record->public_id.' تایید'));
        $prompt=$service->propose($chair,$setting,'/approve '.$record->public_id.' تایید');
        $this->assertStringContainsString($record->public_id,$prompt);
        $this->assertStringNotContainsString('محتوای محرمانه آزمایشی',$prompt);
        preg_match('/\/confirm ([a-f0-9]{24})/',$prompt,$m);
        $this->assertSame(ManagementDirectiveStatus::AwaitingReview,$record->fresh()->status);
        $this->assertStringNotContainsString('ثبت شد.',$service->confirm($manager,$setting,$m[1]));
        $this->assertStringContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $this->assertSame(ManagementDirectiveStatus::Closed,$record->fresh()->status);
        $this->assertStringNotContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $this->assertSame(1,$record->events()->where('event_type','closed')->count());
    }

    public function test_bale_extension_and_reassignment_use_exact_current_request_and_confirmation(): void
    {
        $company=Company::factory()->create();$chair=User::factory()->create(['is_active'=>true]);$employee=User::factory()->create(['is_active'=>true]);$new=User::factory()->create(['is_active'=>true]);
        foreach([[$chair,SecretariatRole::Chair],[$employee,SecretariatRole::Executor],[$new,SecretariatRole::Executor]] as [$u,$role]) SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        $setting=SecretariatBaleSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'token_fingerprint'=>str_repeat('a',64)]);
        $record=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$employee->id,'title'=>'نمونه','description'=>'شرح','expected_result'=>'نتیجه','priority'=>'normal','due_at'=>now()->addDay()->toDateTimeString()],true);
        $service=app(SecretariatBaleActions::class);$due=now()->addDays(3)->format('Y-m-d\TH:i:sP');
        $old=$record->due_at->toIso8601String();
        $prompt=$service->propose($employee,$setting,'/extend '.$record->public_id.' '.$due.'|دلیل');
        preg_match('/\/confirm ([a-f0-9]{24})/',$prompt,$m);
        $this->assertStringContainsString('ثبت شد.',$service->confirm($employee,$setting,$m[1]));
        $this->assertSame($old,$record->fresh()->due_at->toIso8601String());
        $wrong=now()->addDays(4)->format('Y-m-d\TH:i:sP');
        $this->assertNull($service->propose($chair,$setting,'/approveextension '.$record->public_id.' '.$wrong.'|دلیل'));
        $prompt=$service->propose($chair,$setting,'/approveextension '.$record->public_id.' '.$due.'|دلیل');
        preg_match('/\/confirm ([a-f0-9]{24})/',$prompt,$m);
        $this->assertStringContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $this->assertSame(\Illuminate\Support\Carbon::parse($due)->toIso8601String(),$record->fresh()->due_at->toIso8601String());
        $p=$service->propose($chair,$setting,'/reassign '.$record->public_id.' '.$new->id.' تقسیم کار');
        preg_match('/\/confirm ([a-f0-9]{24})/',$p,$m);
        $this->assertStringContainsString('ثبت شد.',$service->confirm($chair,$setting,$m[1]));
        $this->assertSame($new->id,$record->fresh()->assigned_to);
    }
}
