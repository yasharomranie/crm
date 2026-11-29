<?php

namespace Tests\Feature;

use App\Enums\FormFieldType;
use App\Filament\Resources\FormTemplates\Pages\ListFormTemplates;
use App\Models\FormField;
use App\Models\FormTemplate;
use App\Models\User;
use App\Models\WorkflowStep;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FormTemplatePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_template_preview_uses_the_initial_submission_fields_without_saving(): void
    {
        $step = WorkflowStep::factory()->create();
        $template = FormTemplate::factory()->create([
            'title' => 'فرم آزمایشی',
            'is_active' => false,
            'workflow_definition_id' => $step->workflow_definition_id,
        ]);

        foreach ([
            'subject' => FormFieldType::Text,
            'meeting_date' => FormFieldType::DateJalali,
            'follow_up' => FormFieldType::TaskTable,
            'attachment' => FormFieldType::File,
            'location' => FormFieldType::Gps,
            'signature' => FormFieldType::Signature,
        ] as $key => $type) {
            FormField::factory()->for($template)->create([
                'field_key' => $key,
                'field_type' => $type,
                'is_required' => $key === 'subject',
            ]);
        }

        FormField::factory()->for($template)->create([
            'field_key' => 'reviewer_note',
            'workflow_step_id' => $step->getKey(),
        ]);

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ListFormTemplates::class)
            ->assertTableActionExists('preview', fn (Action $action): bool => $action->getModalSubmitAction() === null
                && $action->getModalHeading() === 'پیش‌نمایش فرم «فرم آزمایشی»', $template)
            ->mountTableAction('preview', $template)
            ->assertFormFieldExists('subject', fn ($field): bool => $field instanceof TextInput && $field->isRequired())
            ->assertFormFieldExists('meeting_date', fn ($field): bool => $field instanceof DatePicker)
            ->assertFormFieldExists('follow_up', fn ($field): bool => $field instanceof Repeater)
            ->assertFormFieldExists('attachment', fn ($field): bool => $field instanceof FileUpload && $field->isDisabled())
            ->assertFormFieldExists('location', fn ($field): bool => $field instanceof ViewField && $field->isDisabled())
            ->assertFormFieldExists('signature', fn ($field): bool => $field instanceof ViewField && ! $field->isDisabled())
            ->assertFormFieldDoesNotExist('reviewer_note', 'mountedActionSchema0')
            ->setTableActionData(['subject' => 'این متن آزمایشی است'])
            ->assertTableActionDataSet(['subject' => 'این متن آزمایشی است']);

        $component->callMountedTableAction()
            ->assertHasNoFormErrors()
            ->mountTableAction('preview', $template)
            ->assertTableActionDataSet(['subject' => null]);

        $this->assertFalse($template->fresh()->is_active);
        $this->assertDatabaseCount('form_submissions', 0);
        $this->assertDatabaseCount('form_submission_values', 0);
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_list_permission_alone_does_not_grant_preview_access(): void
    {
        $reader = User::factory()->create();
        $role = Role::create(['name' => 'template-list-reader']);
        $role->givePermissionTo(Permission::findOrCreate('form-templates.view_any'));
        $reader->assignRole($role);
        $template = FormTemplate::factory()->create(['is_active' => false]);

        Livewire::actingAs($reader)
            ->test(ListFormTemplates::class)
            ->assertTableActionHidden('preview', $template);
    }

    public function test_empty_template_has_an_explicit_preview_message(): void
    {
        $template = FormTemplate::factory()->create();

        Livewire::actingAs(User::factory()->create())
            ->test(ListFormTemplates::class)
            ->mountTableAction('preview', $template)
            ->assertSchemaComponentExists('emptyPreview');
    }
}
