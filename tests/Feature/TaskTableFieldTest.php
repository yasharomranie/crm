<?php

namespace Tests\Feature;

use App\Enums\FormFieldType;
use App\Filament\Resources\FormSubmissions\Pages\CreateFormSubmission;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * «جدول وظیفه‌ساز» (phases 1-2 of the form -> tasks plan): a field of
 * repeatable action items, each assigned to a registered user and carrying a
 * stable row id. It is a separate field type, so the ordinary «جدول» is
 * untouched. (Tasks themselves are created in the next step.)
 */
class TaskTableFieldTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: FormTemplate, 1: FormField}
     */
    private function template(): array
    {
        $template = FormTemplate::factory()->create(['workflow_definition_id' => null, 'is_active' => true]);
        $field = FormField::factory()->create([
            'form_template_id' => $template->id,
            'field_key' => 'decisions',
            'label' => 'مصوبات',
            'field_type' => FormFieldType::TaskTable,
        ]);

        return [$template, $field];
    }

    public function test_the_type_exists_and_the_ordinary_table_is_untouched(): void
    {
        $this->assertSame(FormFieldType::TaskTable, FormFieldType::from('task_table'));
        $this->assertSame('جدول وظیفه‌ساز (دستورکار)', FormFieldType::TaskTable->getLabel());
        $this->assertTrue(FormFieldType::TaskTable->storesAsJson());
        $this->assertSame('table', FormFieldType::Table->value);
    }

    public function test_tasks_can_remember_their_source_row_and_one_row_makes_one_task(): void
    {
        $this->assertTrue(Schema::hasColumn('tasks', 'source_key'));

        $first = Task::factory()->create(['source_type' => FormSubmission::class, 'source_id' => 7, 'source_key' => 'row-a']);
        Task::factory()->create(['source_type' => FormSubmission::class, 'source_id' => 7, 'source_key' => 'row-b']);

        $this->assertSame('row-a', $first->fresh()->source_key);

        $this->expectException(QueryException::class);

        Task::factory()->create(['source_type' => FormSubmission::class, 'source_id' => 7, 'source_key' => 'row-a']);
    }

    public function test_existing_tasks_without_a_source_key_are_unaffected(): void
    {
        Task::factory()->count(2)->create(['source_type' => FormSubmission::class, 'source_id' => 7, 'source_key' => null]);

        $this->assertSame(2, Task::whereNull('source_key')->count());
    }

    public function test_submitting_stores_clean_rows_with_a_stable_row_id(): void
    {
        [$template, $field] = $this->template();
        $ali = User::factory()->create(['name' => 'علی رضایی', 'is_active' => true]);
        $sara = User::factory()->create(['name' => 'سارا احمدی', 'is_active' => true]);
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [
                ['title' => 'تهیهٔ گزارش مالی', 'assigned_to' => $ali->id, 'due_date' => '2026-12-06', 'priority' => 'urgent_important'],
                ['title' => 'پیگیری قرارداد', 'assigned_to' => $sara->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $rows = FormSubmission::sole()->values()->where('form_field_id', $field->id)->sole()->value;

        $this->assertCount(2, $rows);
        $this->assertSame('تهیهٔ گزارش مالی', $rows[0]['title']);
        $this->assertSame($ali->id, $rows[0]['assigned_to']);
        $this->assertSame('2026-12-06', $rows[0]['due_date']);
        $this->assertSame('urgent_important', $rows[0]['priority']);
        $this->assertSame('neither', $rows[1]['priority']);
        $this->assertNull($rows[1]['due_date']);
        $this->assertNotEmpty($rows[0]['row_id']);
        $this->assertNotSame($rows[0]['row_id'], $rows[1]['row_id']);
    }

    public function test_a_row_needs_a_title_and_a_registered_active_assignee(): void
    {
        [$template] = $this->template();
        $inactive = User::factory()->create(['is_active' => false]);
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [['title' => 'بدون مسئول', 'assigned_to' => null]])
            ->call('create')
            ->assertHasFormErrors();

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [['title' => 'مسئول غیرفعال', 'assigned_to' => $inactive->id]])
            ->call('create')
            ->assertHasFormErrors();

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [['title' => '', 'assigned_to' => User::factory()->create(['is_active' => true])->id]])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, FormSubmission::count());
    }

    public function test_a_table_with_no_rows_saves_nothing(): void
    {
        [$template, $field] = $this->template();
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(0, FormSubmission::sole()->values()->where('form_field_id', $field->id)->count());
    }

    public function test_a_draft_keeps_every_row_including_a_half_filled_one_and_the_same_row_ids(): void
    {
        [$template, $field] = $this->template();
        $ali = User::factory()->create(['is_active' => true]);
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [
                ['title' => 'کامل', 'assigned_to' => $ali->id],
                ['title' => '', 'assigned_to' => $ali->id, 'note' => 'هنوز عنوان ندارد'],
            ])
            ->call('saveDraft');

        $draft = FormSubmission::sole();
        $saved = $draft->values()->where('form_field_id', $field->id)->sole()->value;

        $this->assertTrue($draft->isUnsubmittedDraft());
        $this->assertCount(2, $saved);

        $resumed = Livewire::withQueryParams(['draft' => $draft->id])->test(CreateFormSubmission::class);
        $restored = array_values($resumed->get('data.decisions'));

        $this->assertSame($saved[0]['row_id'], $restored[0]['row_id']);
        $this->assertSame($saved[1]['row_id'], $restored[1]['row_id']);
        $this->assertSame('هنوز عنوان ندارد', $restored[1]['note']);
    }

    public function test_the_rows_show_on_the_print_page_and_in_the_merged_document(): void
    {
        [$template, $field] = $this->template();
        $template->update(['document_template' => '<p>مصوبات: {{decisions}}</p>']);
        $ali = User::factory()->create(['name' => 'علی رضایی', 'is_active' => true]);
        $submitter = User::factory()->create();
        $this->actingAs($submitter);

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.decisions', [['title' => 'تهیهٔ گزارش مالی', 'assigned_to' => $ali->id, 'due_date' => '2026-12-06']])
            ->call('create')
            ->assertHasNoFormErrors();

        $submission = FormSubmission::sole();
        $body = $submission->mergedDocumentBody();

        $this->assertStringContainsString('<table', $body);
        $this->assertStringContainsString('تهیهٔ گزارش مالی', $body);
        $this->assertStringContainsString('علی رضایی', $body);

        $template->update(['document_template' => null]);

        $this->get(route('form-submissions.print', $submission))
            ->assertSee('تهیهٔ گزارش مالی')
            ->assertSee('علی رضایی');
    }
}
