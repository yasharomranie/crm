<?php

namespace Tests\Feature;

use App\Enums\FormFieldType;
use App\Filament\Resources\FormSubmissions\Pages\CreateFormSubmission;
use App\Filament\Resources\FormTemplates\Schemas\FormTemplateForm;
use App\Models\Company;
use App\Models\Contractor;
use App\Models\Department;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 of "پیمانکار در فرم‌ها": the «انتخاب پیمانکار» field type. The
 * answer is the contractor's id plus a snapshot of its details, limited to the
 * form's own company (and the shared contractors), shown everywhere a
 * submission is shown, and kept when a draft is saved and reopened.
 */
class FormContractorFieldTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: FormTemplate, 1: Company, 2: Contractor, 3: Contractor, 4: Contractor, 5: Contractor}
     */
    private function templateWithContractors(): array
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $department = Department::factory()->create(['company_id' => $company->id]);
        $template = FormTemplate::factory()->create([
            'department_id' => $department->id,
            'workflow_definition_id' => null,
            'is_active' => true,
        ]);
        FormField::factory()->create([
            'form_template_id' => $template->id,
            'field_key' => 'contractor',
            'label' => 'پیمانکار',
            'field_type' => FormFieldType::Contractor,
        ]);

        return [
            $template,
            $company,
            Contractor::factory()->create(['company_id' => $company->id, 'name' => 'پیمانکار خودی', 'national_id' => '10320894961']),
            Contractor::factory()->create(['company_id' => null, 'name' => 'پیمانکار مشترک']),
            Contractor::factory()->create(['company_id' => $other->id, 'name' => 'پیمانکار شرکت دیگر']),
            Contractor::factory()->create(['company_id' => $company->id, 'name' => 'پیمانکار غیرفعال', 'is_active' => false]),
        ];
    }

    public function test_the_type_is_offered_in_the_form_designer(): void
    {
        $this->assertSame(FormFieldType::Contractor, FormFieldType::from('contractor'));
        $this->assertSame('انتخاب پیمانکار (از فهرست پیمانکاران)', FormFieldType::Contractor->getLabel());
        $this->assertTrue(FormFieldType::Contractor->storesAsJson());
    }

    public function test_the_forms_own_and_shared_contractors_are_accepted_but_an_inactive_one_is_not(): void
    {
        [$template, , $own, $shared, , $inactive] = $this->templateWithContractors();
        $this->actingAs(User::factory()->create());

        foreach ([$own, $shared] as $accepted) {
            Livewire::test(CreateFormSubmission::class)
                ->set('data.form_template_id', $template->id)
                ->set('data.contractor', $accepted->id)
                ->call('create')
                ->assertHasNoFormErrors();
        }

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.contractor', $inactive->id)
            ->call('create')
            ->assertHasFormErrors(['contractor']);

        $this->assertSame(2, FormSubmission::count());
    }

    public function test_submitting_stores_the_contractor_with_a_snapshot_that_a_later_edit_does_not_change(): void
    {
        [$template, , $own] = $this->templateWithContractors();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.contractor', $own->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $stored = FormSubmission::sole()->values()->first()->value;

        $this->assertSame($own->id, $stored['id']);
        $this->assertSame('پیمانکار خودی', $stored['name']);
        $this->assertSame('10320894961', $stored['national_id']);

        $own->update(['name' => 'نام تازه', 'national_id' => '99999999999']);

        $again = FormSubmission::sole()->fresh()->values()->first()->value;

        $this->assertSame('پیمانکار خودی', $again['name']);
        $this->assertSame('10320894961', $again['national_id']);
    }

    public function test_a_contractor_of_another_company_is_refused(): void
    {
        [$template, , , , $foreign] = $this->templateWithContractors();
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.contractor', $foreign->id)
            ->call('create')
            ->assertHasFormErrors(['contractor']);

        $this->assertSame(0, FormSubmission::count());
    }

    public function test_the_contractor_shows_on_the_print_and_word_pages_and_in_the_merged_document(): void
    {
        [$template, , $own] = $this->templateWithContractors();
        $template->update(['document_template' => '<p>پیمانکار این قرارداد: {{contractor}}</p>']);
        $submitter = User::factory()->create();
        $this->actingAs($submitter);

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.contractor', $own->id)
            ->call('create');

        $submission = FormSubmission::sole();

        $this->assertStringContainsString('پیمانکار خودی', (string) $submission->mergedDocumentBody());

        $template->update(['document_template' => null]);

        $this->get(route('form-submissions.print', $submission))->assertSee('پیمانکار خودی');
        $this->get(route('form-submissions.export-word', $submission))->assertSee('پیمانکار خودی');
    }

    public function test_a_draft_remembers_the_picked_contractor_and_reopens_with_it(): void
    {
        [$template, , $own] = $this->templateWithContractors();
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.contractor', $own->id)
            ->call('saveDraft');

        $draft = FormSubmission::sole();

        $this->assertTrue($draft->isUnsubmittedDraft());

        $resumed = Livewire::withQueryParams(['draft' => $draft->id])->test(CreateFormSubmission::class);

        $this->assertEquals($own->id, $resumed->get('data.contractor'));

        $resumed->call('create')->assertHasNoFormErrors();

        $this->assertFalse($draft->fresh()->isUnsubmittedDraft());
        $this->assertSame('پیمانکار خودی', $draft->fresh()->values()->first()->value['name']);
    }

    public function test_a_deleted_contractor_still_shows_its_name_on_old_submissions(): void
    {
        [$template, , $own] = $this->templateWithContractors();
        $submitter = User::factory()->create();
        $this->actingAs($submitter);

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.contractor', $own->id)
            ->call('create');

        $own->delete();

        $this->get(route('form-submissions.print', FormSubmission::sole()))->assertSee('پیمانکار خودی');
    }
    private function submitWithContractor(FormTemplate $template, Contractor $contractor): FormSubmission
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateFormSubmission::class)
            ->set('data.form_template_id', $template->id)
            ->set('data.contractor', $contractor->id)
            ->call('create')
            ->assertHasNoFormErrors();

        return FormSubmission::query()->latest('id')->firstOrFail();
    }

    public function test_the_document_text_can_place_each_contractor_detail_where_it_is_wanted(): void
    {
        [$template, , $own] = $this->templateWithContractors();
        $own->update([
            'representative_name' => 'علی رضایی', 'representative_role' => 'مدیرعامل',
            'address' => 'تهران، خیابان آزادی', 'phone' => '02112345678', 'iban' => 'IR062960000000100324200001',
        ]);
        $template->update(['document_template' => '<p>این قرارداد با {{contractor.name}} به شناسهٔ ملی {{ contractor.national_id }} و به نمایندگی {{contractor.representative_name}} ({{contractor.representative_role}}) به نشانی {{contractor.address}} تلفن {{contractor.phone}} شبا {{contractor.iban}} است.</p>']);

        $body = $this->submitWithContractor($template, $own)->mergedDocumentBody();

        $this->assertStringContainsString('با پیمانکار خودی به شناسهٔ ملی ۱۰۳۲۰۸۹۴۹۶۱ و به نمایندگی علی رضایی (مدیرعامل)', $body);
        $this->assertStringContainsString('به نشانی تهران، خیابان آزادی تلفن ۰۲۱۱۲۳۴۵۶۷۸ شبا IR062960000000100324200001', $body);
    }

    public function test_the_rich_editors_merge_tag_chip_form_works_for_contractor_details_too(): void
    {
        [$template, , $own] = $this->templateWithContractors();
        $template->update(['document_template' => '<p>پیمانکار: <span data-type="mergeTag" data-id="contractor.name">پیمانکار - نام</span></p>']);

        $body = $this->submitWithContractor($template, $own)->mergedDocumentBody();

        $this->assertStringContainsString('پیمانکار: پیمانکار خودی', $body);
        $this->assertStringNotContainsString('data-type', $body);
    }

    public function test_the_document_text_keeps_the_old_details_after_the_contractor_is_edited(): void
    {
        [$template, , $own] = $this->templateWithContractors();
        $template->update(['document_template' => '<p>{{contractor.name}} / {{contractor.national_id}}</p>']);
        $submission = $this->submitWithContractor($template, $own);

        $own->update(['name' => 'نام تازه', 'national_id' => '99999999999']);

        $this->assertStringContainsString('پیمانکار خودی / ۱۰۳۲۰۸۹۴۹۶۱', $submission->fresh()->mergedDocumentBody());
    }

    public function test_an_empty_detail_a_wrong_property_and_a_non_contractor_field_are_handled(): void
    {
        [$template, , $own] = $this->templateWithContractors();
        $own->update(['economic_code' => null]);
        FormField::factory()->create(['form_template_id' => $template->id, 'field_key' => 'notes', 'field_type' => FormFieldType::Text]);
        $template->update(['document_template' => '<p>[{{contractor.economic_code}}] [{{contractor.nope}}] [{{notes.name}}] [{{missing.name}}]</p>']);

        $body = $this->submitWithContractor($template, $own)->mergedDocumentBody();

        $this->assertStringContainsString('[..........]', $body);
        $this->assertStringContainsString('[کلید فیلد نامعتبر: contractor.nope]', $body);
        $this->assertStringContainsString('[کلید فیلد نامعتبر: notes.name]', $body);
        $this->assertStringContainsString('[کلید فیلد نامعتبر: missing.name]', $body);
    }

    public function test_the_editors_merge_tag_list_offers_one_tag_per_contractor_detail(): void
    {
        [$template] = $this->templateWithContractors();

        $tags = FormTemplateForm::documentMergeTags($template->fresh());

        $this->assertSame('پیمانکار', $tags['contractor']);
        $this->assertSame('پیمانکار - نام', $tags['contractor.name']);
        $this->assertSame('پیمانکار - شناسهٔ ملی / کد ملی', $tags['contractor.national_id']);
        $this->assertArrayHasKey('contractor.iban', $tags);
        $this->assertCount(1 + count(Contractor::MERGE_PROPERTIES), $tags);
    }
}
