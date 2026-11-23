<?php

namespace Tests\Feature;

use App\Domain\Forms\FormTaskGenerator;
use App\Enums\ApproverType;
use App\Enums\FormFieldType;
use App\Enums\FormSubmissionStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Filament\Resources\FormSubmissions\Pages\CreateFormSubmission;
use App\Filament\Resources\FormSubmissions\Pages\ViewFormSubmission;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 3 of the form -> tasks plan: once a submission is finally approved, each
 * row of its «جدول وظیفه‌ساز» becomes one task for the row's assignee - once,
 * never from a draft or a pending form, cancelled again if the form is
 * rejected or cancelled, and with its status shown back in the form.
 */
class FormTaskGenerationTest extends TestCase
{
    use RefreshDatabase;

    private function template(?WorkflowDefinition $workflow = null): FormTemplate
    {
        $template = FormTemplate::factory()->create([
            'workflow_definition_id' => $workflow?->id,
            'is_active' => true,
            'title' => 'صورتجلسهٔ کمیسیون',
        ]);
        FormField::factory()->create([
            'form_template_id' => $template->id,
            'field_key' => 'decisions',
            'label' => 'مصوبات',
            'field_type' => FormFieldType::TaskTable,
        ]);

        return $template;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function submit(FormTemplate $template, array $rows, ?User $submitter = null): FormSubmission
    {
        $this->actingAs($submitter ?? User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', $rows)
            ->call('create')
            ->assertHasNoFormErrors();

        return FormSubmission::query()->latest('id')->firstOrFail();
    }

    public function test_an_approved_form_makes_one_task_per_row_for_each_assignee(): void
    {
        $ali = User::factory()->create(['is_active' => true]);
        $sara = User::factory()->create(['is_active' => true]);
        $submitter = User::factory()->create();

        $submission = $this->submit($this->template(), [
            ['title' => 'تهیهٔ گزارش مالی', 'assigned_to' => $ali->id, 'due_date' => '2026-12-06', 'priority' => 'urgent_important', 'note' => 'تا قبل از جلسه'],
            ['title' => 'پیگیری قرارداد', 'assigned_to' => $sara->id],
        ], $submitter);

        $this->assertSame(FormSubmissionStatus::Approved, $submission->status);
        $this->assertSame(2, Task::count());

        $task = Task::where('assigned_to', $ali->id)->sole();

        $this->assertSame('تهیهٔ گزارش مالی', $task->title);
        $this->assertSame(TaskType::FromForm, $task->task_type);
        $this->assertSame(TaskStatus::Todo, $task->status);
        $this->assertSame(TaskPriority::UrgentImportant, $task->priority);
        $this->assertSame($submitter->id, $task->assigned_by);
        $this->assertSame('2026-12-06', $task->due_at->toDateString());
        $this->assertSame(FormSubmission::class, $task->source_type);
        $this->assertSame($submission->id, $task->source_id);
        $this->assertStringContainsString('تا قبل از جلسه', $task->description);
        $this->assertStringContainsString($submission->reference_code, $task->description);

        $rows = $submission->values()->first()->value;
        $this->assertSame($rows[0]['row_id'], $task->source_key);

        $this->assertNull(Task::where('assigned_to', $sara->id)->sole()->due_at);
    }

    public function test_a_draft_and_a_pending_form_make_no_tasks_until_the_form_is_approved(): void
    {
        $approver = User::factory()->create();
        $workflow = WorkflowDefinition::factory()->create();
        WorkflowStep::factory()->create([
            'workflow_definition_id' => $workflow->id, 'step_order' => 1,
            'approver_type' => ApproverType::SpecificUser, 'approver_user_id' => $approver->id,
        ]);
        $template = $this->template($workflow);
        $ali = User::factory()->create(['is_active' => true]);

        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [['title' => 'پیش‌نویس', 'assigned_to' => $ali->id]])
            ->call('saveDraft');

        $this->assertSame(0, Task::count());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [['title' => 'در انتظار تأیید', 'assigned_to' => $ali->id]])
            ->call('create');

        $pending = FormSubmission::where('status', FormSubmissionStatus::PendingApproval)->sole();

        $this->assertSame(0, Task::count());

        $pending->update(['status' => FormSubmissionStatus::Approved]);

        $this->assertSame(1, Task::count());
        $this->assertSame('در انتظار تأیید', Task::sole()->title);
    }

    public function test_running_it_again_never_duplicates_a_task(): void
    {
        $ali = User::factory()->create(['is_active' => true]);
        $submission = $this->submit($this->template(), [['title' => 'یک کار', 'assigned_to' => $ali->id]]);

        $this->assertSame(1, Task::count());
        $this->assertSame(0, FormTaskGenerator::createFor($submission));
        $this->assertSame(1, Task::count());
    }

    public function test_a_rejected_or_cancelled_form_cancels_its_open_tasks_but_keeps_finished_ones(): void
    {
        $ali = User::factory()->create(['is_active' => true]);
        $submission = $this->submit($this->template(), [
            ['title' => 'باز', 'assigned_to' => $ali->id],
            ['title' => 'انجام‌شده', 'assigned_to' => $ali->id],
        ]);

        Task::where('title', 'انجام‌شده')->update(['status' => TaskStatus::Done->value]);

        $submission->update(['status' => FormSubmissionStatus::Rejected]);

        $this->assertSame(TaskStatus::Cancelled, Task::where('title', 'باز')->sole()->status);
        $this->assertSame(TaskStatus::Done, Task::where('title', 'انجام‌شده')->sole()->status);
    }

    public function test_a_row_whose_assignee_is_no_longer_active_is_skipped_without_blocking_the_approval(): void
    {
        $ali = User::factory()->create(['is_active' => true]);
        $template = $this->template();
        $submission = FormSubmission::factory()->create(['form_template_id' => $template->id, 'status' => FormSubmissionStatus::Draft]);
        $submission->values()->create([
            'form_field_id' => $template->fields()->sole()->id,
            'value_json' => [
                ['row_id' => 'row-1', 'title' => 'فعال', 'assigned_to' => $ali->id, 'due_date' => null, 'priority' => 'neither', 'note' => null],
                ['row_id' => 'row-2', 'title' => 'غیرفعال', 'assigned_to' => User::factory()->create(['is_active' => false])->id, 'due_date' => null, 'priority' => 'neither', 'note' => null],
                ['row_id' => 'row-3', 'title' => 'کاربر ناموجود', 'assigned_to' => 999999, 'due_date' => null, 'priority' => 'neither', 'note' => null],
            ],
        ]);

        $submission->update(['status' => FormSubmissionStatus::Approved]);

        $this->assertSame(FormSubmissionStatus::Approved, $submission->fresh()->status);
        $this->assertSame(['فعال'], Task::pluck('title')->all());
    }

    public function test_the_tasks_status_shows_back_in_the_form_and_the_task_is_in_the_assignees_list(): void
    {
        $ali = User::factory()->create(['is_active' => true]);
        $submission = $this->submit($this->template(), [['title' => 'گزارش بنویس', 'assigned_to' => $ali->id]], $submitter = User::factory()->create());
        $task = Task::sole();
        $rowId = $task->source_key;

        $this->assertSame(TaskStatus::Todo, FormTaskGenerator::statusesFor($submission)[$rowId]);

        Livewire::actingAs($ali)->test(ListTasks::class)->assertCanSeeTableRecords([$task]);

        $task->update(['status' => TaskStatus::Done, 'completed_at' => now()]);

        $this->assertSame(TaskStatus::Done, FormTaskGenerator::statusesFor($submission)[$rowId]);

        $this->actingAs($submitter)
            ->get(route('form-submissions.print', $submission))
            ->assertSee(TaskStatus::Done->getLabel());
    }

    public function test_an_assignee_can_complete_only_their_own_open_row_from_the_form(): void
    {
        $assignee = User::factory()->create(['is_active' => true]);
        $other = User::factory()->create(['is_active' => true]);
        $submission = $this->submit($this->template(), [
            ['title' => 'وظیفهٔ من', 'assigned_to' => $assignee->id],
            ['title' => 'وظیفهٔ دیگر', 'assigned_to' => $other->id],
        ], $assignee);

        $task = Task::query()->where('assigned_to', $assignee->id)->sole();
        $otherTask = Task::query()->where('assigned_to', $other->id)->sole();

        $page = Livewire::test(ViewFormSubmission::class, ['record' => $submission->getRouteKey()])
            ->assertSee('تکمیل وظیفه')
            ->call('completeFormTask', $otherTask->id);

        $this->assertSame(TaskStatus::Todo, $otherTask->fresh()->status);

        $page->call('completeFormTask', $task->id)
            ->assertSee(TaskStatus::Done->getLabel())
            ->assertDontSee('تکمیل وظیفه');

        $task->refresh();
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertNotNull($task->completed_at);

        $this->travel(1)->minute();
        $page->call('completeFormTask', $task->id);
        $this->assertTrue($task->completed_at->equalTo($task->fresh()->completed_at));
    }

    public function test_a_form_without_a_task_table_makes_no_tasks(): void
    {
        $template = FormTemplate::factory()->create(['workflow_definition_id' => null, 'is_active' => true]);

        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(0, Task::count());
    }
}
