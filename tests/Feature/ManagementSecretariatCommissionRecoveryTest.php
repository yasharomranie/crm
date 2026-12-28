<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\CommissionAgenda;
use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Enums\FormSubmissionStatus;
use App\Enums\ManagementDirectiveStatus;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\SecretariatAgendaEntry;
use App\Models\SecretariatCommission;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManagementSecretariatCommissionRecoveryTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $company,SecretariatRole $role): User
    {
        $u=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        return $u;
    }
    public function test_private_draft_cancellation_requeues_and_final_annex_is_immutable_and_scoped(): void
    {
        Storage::fake(config('filesystems.default'));
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $secretary=$this->member($company,SecretariatRole::CommissionSecretary);
        $worker=$this->member($company,SecretariatRole::Executor);
        $other=$this->member($company,SecretariatRole::CommissionSecretary);
        $template=FormTemplate::factory()->create(['is_active'=>true,'workflow_definition_id'=>null]);
        $commission=SecretariatCommission::forceCreate(['company_id'=>$company->id,'form_template_id'=>$template->id,'name'=>'کمیسیون نمونه','is_active'=>true]);
        $commission->secretaries()->attach($secretary);
        $d=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'title'=>'SYNTH-PRIVATE-COMMISSION','description'=>'شرح خصوصی','expected_result'=>'نتیجه','priority'=>'normal','confidential'=>true]);
        $agenda=app(CommissionAgenda::class);
        $agenda->queue($chair,$d,$commission);
        $draft=fn()=>FormSubmission::factory()->create(['form_template_id'=>$template->id,'submitted_by'=>$secretary->id,'submitted_at'=>null,'status'=>FormSubmissionStatus::Draft]);
        $first=$draft();
        $agenda->attachPending($secretary,$first);
        try {$agenda->assertReady($first);$this->fail('Decision required');}catch(ValidationException){}
        $agenda->cancelDraft($secretary,$first);
        $agenda->cancelDraft($secretary,$first);
        $this->assertTrue($first->fresh()->isUnsubmittedDraft());
        $this->assertFalse(FormSubmission::unsubmittedDrafts()->whereKey($first->id)->exists());
        $this->assertFalse($first->fresh()->isVisibleTo($other));
        $this->assertSame(1,$agenda->queuedEntries($secretary,$template->id)->count());
        $second=$draft();$agenda->attachPending($secretary,$second);
        $entry=SecretariatAgendaEntry::where('form_submission_id',$second->id)->sole();
        $agenda->recordDecision($secretary,$entry,['decision'=>'approved_for_execution','decision_note'=>'تصمیم نمونه','proposed_assignee'=>$worker->id,'proposed_due_at'=>now()->addDay()->toDateTimeString()]);
        $agenda->assertReady($second);
        $second->update(['submitted_at'=>now(),'status'=>FormSubmissionStatus::Approved]);
        $this->assertSame(ManagementDirectiveStatus::Issued,$d->fresh()->status);
        $this->assertSame(0,$agenda->reconcile());
        $word=$this->actingAs($secretary)->get(route('management-secretariat.commission-annex',['submission'=>$second->id,'word'=>1]))->assertOk()->assertSee('SYNTH-PRIVATE-COMMISSION');
        $this->assertStringContainsString('private',$word->headers->get('Cache-Control'));
        $this->actingAs($other)->get(route('management-secretariat.commission-annex',['submission'=>$second->id]))->assertForbidden();
        $archive=$second->fresh()->document;
        $this->assertNotNull($archive);
        $this->assertStringNotContainsString('SYNTH-PRIVATE-COMMISSION',Storage::disk()->get($archive->file_path));
        $this->expectException(\LogicException::class);
        $entry->fresh()->forceFill(['decision_note'=>'تغییر غیرمجاز'])->save();
    }
}
