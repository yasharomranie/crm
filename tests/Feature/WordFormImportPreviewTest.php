<?php

namespace Tests\Feature;

use App\Enums\FormFieldType;
use App\Filament\Resources\FormTemplates\Pages\ListFormTemplates;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class WordFormImportPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_allows_a_whole_table_to_be_kept_in_the_document(): void
    {
        $file = tmpfile();
        $path = stream_get_meta_data($file)['uri'];
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));
        $zip->addFromString('word/document.xml', <<<'XML'
            <w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
              <w:body>
                <w:p><w:r><w:t>نام: ....</w:t></w:r></w:p>
                <w:tbl>
                  <w:tr><w:tc><w:p><w:r><w:t>شرح</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>تعداد</w:t></w:r></w:p></w:tc></w:tr>
                  <w:tr><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc></w:tr>
                </w:tbl>
              </w:body>
            </w:document>
            XML);
        $zip->close();
        $upload = UploadedFile::fake()->createWithContent('form.docx', file_get_contents($path));
        fclose($file);

        $preview = Livewire::actingAs(User::factory()->create())
            ->test(ListFormTemplates::class)
            ->mountAction('importWord')
            ->fillForm(['document' => $upload])
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertSet('wordTablePreview.2.proposed_type', FormFieldType::Table->value)
            ->assertSet('wordFieldPreview.0', 'نام — متن کوتاه');

        $this->assertDatabaseCount('form_templates', 0);

        $preview->fillForm(['table_overrides' => [2 => 'skip']])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $template = FormTemplate::query()->sole();
        $this->assertFalse($template->is_active);
        $this->assertSame([FormFieldType::Text], $template->fields->pluck('field_type')->all());
        $this->assertStringContainsString('<table>', $template->document_template);
    }
}
