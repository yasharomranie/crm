<?php

namespace Tests\Feature;

use App\Domain\Forms\FormSubmissionDraft;
use App\Enums\FormFieldType;
use App\Enums\FormSubmissionStatus;
use App\Filament\Resources\FormSubmissions\Pages\CreateFormSubmission;
use App\Filament\Resources\FormSubmissions\Pages\ListFormSubmissions;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "ذخیره پیش‌نویس": a long form can be saved half-filled (by hand or by the
 * one-minute autosave), reopened later with everything still in it, and
 * submitted for real from there. A draft is a Draft-status submission with no
 * submitted_at, and it is private to its author.
 */
class FormSubmissionDraftTest extends TestCase
{
    use RefreshDatabase;

    private function templateWithRequiredSubject(): array
    {
        $template = FormTemplate::factory()->create(['workflow_definition_id' => null, 'is_active' => true]);
        $subject = FormField::factory()->create([
            'form_template_id' => $template->id,
            'field_key' => 'subject',
            'field_type' => FormFieldType::Text,
            'is_required' => true,
        ]);
        $notes = FormField::factory()->create([
            'form_template_id' => $template->id,
            'field_key' => 'notes',
            'field_type' => FormFieldType::Textarea,
        ]);

        return [$template, $subject, $notes];
    }

    public function test_save_draft_stores_a_half_filled_form_without_validation_or_a_workflow(): void
    {
        [$template, $subject] = $this->templateWithRequiredSubject();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.notes', 'نیمه‌کاره')
            ->call('saveDraft')
            ->assertHasNoFormErrors();

        $draft = FormSubmission::sole();

        $this->assertSame(FormSubmissionStatus::Draft, $draft->status);
        $this->assertNull($draft->submitted_at);
        $this->assertSame($user->id, $draft->submitted_by);
        $this->assertTrue($draft->isUnsubmittedDraft());
        $this->assertNull($draft->workflowInstance);
        $this->assertSame(1, $draft->values()->count());
        $this->assertSame('نیمه‌کاره', $draft->values()->first()->value);
    }

    public function test_saving_again_updates_the_same_draft_instead_of_creating_another(): void
    {
        [$template] = $this->templateWithRequiredSubject();
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.notes', 'اول')
            ->call('saveDraft')
            ->set('data.notes', 'دوم')
            ->call('saveDraft');

        $this->assertSame(1, FormSubmission::count());
        $this->assertSame('دوم', FormSubmission::sole()->values()->first()->value);
    }

    public function test_the_autosave_does_nothing_for_an_untouched_form_and_saves_once_something_is_typed(): void
    {
        [$template] = $this->templateWithRequiredSubject();
        $this->actingAs(User::factory()->create());

        $component = Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->call('autosaveDraft');

        $this->assertSame(0, FormSubmission::count());

        $component->set('data.subject', 'در حال نوشتن')->call('autosaveDraft');

        $this->assertSame(1, FormSubmission::count());

        // Nothing changed since the last save: still one draft, same answer.
        $component->call('autosaveDraft');
        $this->assertSame(1, FormSubmission::count());

        $component->set('data.subject', 'نوشتن ادامه دارد')->call('autosaveDraft');
        $this->assertSame(1, FormSubmission::count());
        $this->assertSame('نوشتن ادامه دارد', FormSubmission::sole()->values()->first()->value);
    }

    public function test_reopening_a_draft_restores_the_answers_and_submitting_turns_it_into_the_real_submission(): void
    {
        [$template] = $this->templateWithRequiredSubject();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.subject', 'ادامه می‌دهم')
            ->call('saveDraft');

        $draft = FormSubmission::sole();

        $resumed = Livewire::withQueryParams(['draft' => $draft->id])->test(CreateFormSubmission::class);

        $this->assertEquals($template->id, $resumed->get('data.form_template_id'));
        $this->assertSame('ادامه می‌دهم', $resumed->get('data.subject'));

        $resumed->set('data.notes', 'کامل شد')->call('create')->assertHasNoFormErrors();

        $this->assertSame(1, FormSubmission::count());

        $submission = FormSubmission::sole();

        $this->assertSame($draft->id, $submission->id);
        $this->assertNotNull($submission->submitted_at);
        $this->assertFalse($submission->isUnsubmittedDraft());
        $this->assertSame(FormSubmissionStatus::Approved, $submission->status);
        $this->assertSame(2, $submission->values()->count());
    }

    public function test_someone_elses_draft_cannot_be_reopened(): void
    {
        [$template] = $this->templateWithRequiredSubject();
        $owner = User::factory()->create();
        $draft = FormSubmission::factory()->create([
            'form_template_id' => $template->id,
            'submitted_by' => $owner->id,
            'status' => FormSubmissionStatus::Draft,
            'submitted_at' => null,
        ]);

        $this->actingAs(User::factory()->create());

        $component = Livewire::withQueryParams(['draft' => $draft->id])->test(CreateFormSubmission::class);

        $this->assertNull($component->get('draftId'));
    }

    public function test_a_draft_is_private_even_from_admins_and_view_all_holders(): void
    {
        $author = User::factory()->create();
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin']));

        $draft = FormSubmission::factory()->create([
            'submitted_by' => $author->id,
            'status' => FormSubmissionStatus::Draft,
            'submitted_at' => null,
        ]);
        $submitted = FormSubmission::factory()->create([
            'submitted_by' => $author->id,
            'status' => FormSubmissionStatus::PendingApproval,
            'submitted_at' => now(),
        ]);

        $this->assertTrue($draft->isVisibleTo($author));
        $this->assertFalse($draft->isVisibleTo($admin));
        $this->assertTrue($submitted->isVisibleTo($admin));

        $this->assertSame([$draft->id, $submitted->id], FormSubmission::query()->visibleTo($author)->orderBy('id')->pluck('id')->all());
        $this->assertSame([$submitted->id], FormSubmission::query()->visibleTo($admin)->pluck('id')->all());
    }

    public function test_the_drafts_tab_lists_only_my_drafts_and_the_other_tabs_hide_them(): void
    {
        $me = User::factory()->create();
        $draft = FormSubmission::factory()->create(['submitted_by' => $me->id, 'status' => FormSubmissionStatus::Draft, 'submitted_at' => null]);
        $sent = FormSubmission::factory()->create(['submitted_by' => $me->id, 'status' => FormSubmissionStatus::PendingApproval, 'submitted_at' => now()]);

        $this->actingAs($me);

        Livewire::test(ListFormSubmissions::class)
            ->set('activeTab', 'drafts')
            ->assertCanSeeTableRecords([$draft])
            ->assertCanNotSeeTableRecords([$sent]);

        Livewire::test(ListFormSubmissions::class)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$sent])
            ->assertCanNotSeeTableRecords([$draft]);

        Livewire::test(ListFormSubmissions::class)
            ->set('activeTab', 'mine')
            ->assertCanSeeTableRecords([$sent])
            ->assertCanNotSeeTableRecords([$draft]);
    }

    public function test_an_author_can_delete_their_own_draft(): void
    {
        $me = User::factory()->create();
        $mine = FormSubmission::factory()->create(['submitted_by' => $me->id, 'status' => FormSubmissionStatus::Draft, 'submitted_at' => null]);

        $this->actingAs($me);

        Livewire::test(ListFormSubmissions::class)
            ->set('activeTab', 'drafts')
            ->callTableAction('deleteDraft', $mine);

        $this->assertModelMissing($mine);
    }

    public function test_every_answer_type_survives_a_save_and_resume_round_trip(): void
    {
        $template = FormTemplate::factory()->create(['workflow_definition_id' => null, 'is_active' => true]);
        $fields = [
            'amount' => FormField::factory()->create(['form_template_id' => $template->id, 'field_key' => 'amount', 'field_type' => FormFieldType::Number]),
            'visit_date' => FormField::factory()->create(['form_template_id' => $template->id, 'field_key' => 'visit_date', 'field_type' => FormFieldType::DateJalali]),
            'agreed' => FormField::factory()->create(['form_template_id' => $template->id, 'field_key' => 'agreed', 'field_type' => FormFieldType::Checkbox]),
            'place' => FormField::factory()->create(['form_template_id' => $template->id, 'field_key' => 'place', 'field_type' => FormFieldType::Gps]),
            'rows' => FormField::factory()->create(['form_template_id' => $template->id, 'field_key' => 'rows', 'field_type' => FormFieldType::Table, 'table_columns' => [['key' => 'item', 'label' => 'کالا', 'type' => 'text']]]),
            'empty' => FormField::factory()->create(['form_template_id' => $template->id, 'field_key' => 'empty', 'field_type' => FormFieldType::Text]),
        ];
        $user = User::factory()->create();

        $draft = FormSubmissionDraft::save($template->load('generalFields'), $user, [
            'amount' => '1500',
            'visit_date' => '2026-11-18',
            'agreed' => true,
            'place' => '{"lat":35.7,"lng":51.4}',
            'rows' => [['item' => 'میز'], ['item' => 'صندلی']],
            'empty' => '',
        ]);

        $state = FormSubmissionDraft::stateFor($draft->fresh());

        $this->assertSame($template->id, $state['form_template_id']);
        $this->assertEquals(1500, $state['amount']);
        $this->assertSame('2026-11-18', $state['visit_date']);
        $this->assertTrue($state['agreed']);
        $this->assertSame(['lat' => 35.7, 'lng' => 51.4], json_decode($state['place'], true));
        $this->assertSame([['item' => 'میز'], ['item' => 'صندلی']], $state['rows']);
        $this->assertNull($state['empty']);
        $this->assertSame(5, $draft->values()->count());
        $this->assertCount(count($fields), array_diff_key($state, ['form_template_id' => 1]));
    }
}
