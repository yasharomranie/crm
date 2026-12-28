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
use Tests\TestCase;

class ManagementSecretariatCommissionTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, SecretariatRole $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        SecretariatMembership::forceCreate(['company_id' => $company->id, 'user_id' => $user->id, 'role' => $role, 'is_active' => true]);
        return $user;
    }

    public function test_commission_decisions_are_linked_idempotently_without_changing_original_form_fields(): void
    {
        $company = Company::factory()->create();
        $chair = $this->member($company, SecretariatRole::Chair);
        $secretary = $this->member($company, SecretariatRole::CommissionSecretary);
        $worker = $this->member($company, SecretariatRole::Executor);
        $unrelatedSecretary = $this->member($company, SecretariatRole::CommissionSecretary);
        $template = FormTemplate::factory()->create(['is_active' => true, 'workflow_definition_id' => null]);
        $commission = SecretariatCommission::forceCreate(['company_id' => $company->id, 'form_template_id' => $template->id, 'name' => 'آزمون کمیسیون', 'is_active' => true]);
        $commission->secretaries()->attach($secretary);
        $directive = app(DirectiveCreator::class)->create($chair, [
            'company_id' => $company->id, 'title' => 'مصوبه آزمایشی', 'description' => 'شرح', 'expected_result' => 'نتیجه', 'priority' => 'normal',
        ]);
        $agenda = app(CommissionAgenda::class);
        $entry = $agenda->queue($chair, $directive, $commission);
        $this->assertSame($entry->id, $agenda->queue($chair, $directive, $commission)->id);
        $this->assertSame(0, $agenda->queuedEntries($unrelatedSecretary, $template->id)->count());
        $submission = FormSubmission::factory()->create(['form_template_id' => $template->id, 'submitted_by' => $secretary->id,
            'submitted_at' => null, 'status' => FormSubmissionStatus::Draft]);
        $originalValues = $submission->values()->count();
        $this->assertSame(1, $agenda->attachPending($secretary, $submission));
        $this->assertSame(0, $agenda->attachPending($secretary, $submission));
        $this->assertSame($originalValues, $submission->values()->count());
        $this->assertSame(1, $agenda->visibleEntries($secretary, $submission)->count());
        $this->assertSame(0, $agenda->visibleEntries($unrelatedSecretary, $submission)->count());

        $agenda->recordDecision($secretary, $entry->fresh(), ['decision' => 'approved_for_execution', 'decision_note' => 'نتیجه',
            'proposed_assignee' => $worker->id, 'proposed_due_at' => now()->addDay()->toDateTimeString()]);
        $this->assertSame(0, $agenda->finalizeApproved($submission));
        $submission->update(['submitted_at' => now(), 'status' => FormSubmissionStatus::Approved]);
        $this->assertSame(ManagementDirectiveStatus::Issued, $directive->fresh()->status);
        $this->assertSame($worker->id, $directive->fresh()->assigned_to);
        $this->assertSame(0, $agenda->finalizeApproved($submission));
        $this->assertSame(1, SecretariatAgendaEntry::where('directive_id', $directive->id)->count());
        $this->assertSame('finalized', $entry->fresh()->state);
        $this->assertNull($entry->fresh()->active_key);
        $this->assertSame($originalValues, $submission->values()->count());
    }
}
