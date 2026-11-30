<?php

namespace Tests\Feature;

use App\Domain\Forms\WordFormAdvisor;
use App\Enums\FormFieldType;
use App\Filament\Resources\FormTemplates\Pages\ListFormTemplates;
use App\Models\AiProvider;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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

    public function test_preview_applies_an_override_to_one_fixed_grid_cell(): void
    {
        $file = tmpfile();
        $path = stream_get_meta_data($file)['uri'];
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));
        $zip->addFromString('word/document.xml', <<<'XML'
            <w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
              <w:body><w:tbl>
                <w:tr><w:tc><w:p><w:r><w:t>موضوع</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>هفته قبل</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>توضیحات</w:t></w:r></w:p></w:tc></w:tr>
                <w:tr><w:tc><w:p><w:r><w:t>تعداد بازدید</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc></w:tr>
                <w:tr><w:tc><w:p><w:r><w:t>تعداد پست</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc></w:tr>
              </w:tbl></w:body>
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
            ->assertSet('wordTablePreview.1.proposed_type', 'fixed_grid');

        $cellId = $preview->get('wordTablePreview')[1]['grid']['rows'][0][1]['id'];
        $preview->fillForm(['grid_overrides' => [$cellId => 'text']])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $template = FormTemplate::query()->sole();
        $this->assertSame([
            FormFieldType::Text,
            FormFieldType::Textarea,
            FormFieldType::Number,
            FormFieldType::Textarea,
        ], $template->fields->pluck('field_type')->all());
    }

    public function test_smart_review_maps_source_blanks_and_tables_without_rewriting_text(): void
    {
        AiProvider::factory()->create(['is_active' => true]);
        Http::fake(['*' => Http::response(['choices' => [['message' => [
            'content' => json_encode([
                'blanks' => [
                    '2:0' => ['label' => 'نام متقاضی', 'type' => 'text'],
                    '99:0' => ['label' => 'فیلد ساختگی', 'type' => 'text'],
                ],
                'task_tables' => [4, 88],
            ], JSON_UNESCAPED_UNICODE),
        ]]]])]);

        $file = tmpfile();
        $path = stream_get_meta_data($file)['uri'];
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));
        $zip->addFromString('word/document.xml', <<<'XML'
            <w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
              <w:body>
                <w:p><w:r><w:t>این جملهٔ ثابت باید باقی بماند.</w:t></w:r></w:p>
                <w:p><w:r><w:t>........ (نام متقاضی)</w:t></w:r></w:p>
                <w:p><w:r><w:t>تعهدات اجرایی</w:t></w:r></w:p>
                <w:tbl>
                  <w:tr><w:tc><w:p><w:r><w:t>شرح</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>مسئول</w:t></w:r></w:p></w:tc></w:tr>
                  <w:tr><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc></w:tr>
                </w:tbl>
              </w:body>
            </w:document>
            XML);
        $zip->close();
        $upload = UploadedFile::fake()->createWithContent('form.docx', file_get_contents($path));
        fclose($file);

        $page = Livewire::actingAs(User::factory()->create())
            ->test(ListFormTemplates::class)
            ->mountAction('importWord')
            ->fillForm(['document' => $upload, 'smart_review' => true])
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertSet('wordTablePreview.4.proposed_type', FormFieldType::TaskTable->value)
            ->assertSet('wordFieldPreview.0', 'نام متقاضی — متن کوتاه');

        $this->assertDatabaseCount('form_templates', 0);
        $page->callMountedAction()->assertHasNoFormErrors();

        $template = FormTemplate::query()->sole();
        $this->assertSame([FormFieldType::Text, FormFieldType::TaskTable], $template->fields->pluck('field_type')->all());
        $this->assertStringContainsString('این جملهٔ ثابت باید باقی بماند.', $template->document_template);
        $this->assertStringContainsString('{{field_1}} (نام متقاضی)', $template->document_template);
        $this->assertDatabaseCount('tasks', 0);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => ! str_contains($request['messages'][1]['content'], 'این جملهٔ ثابت'));
    }

    public function test_smart_review_falls_back_when_the_provider_returns_invalid_content(): void
    {
        AiProvider::factory()->create(['is_active' => true]);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'متن بازنویسی‌شده']]]])]);

        $review = app(WordFormAdvisor::class)->suggest([
            'candidates' => ['2:0' => ['before' => '', 'after' => 'نام متقاضی']],
            'tables' => [],
        ]);

        $this->assertSame([], $review['blanks']);
        $this->assertSame([], $review['tables']);
        $this->assertNotNull($review['warning']);
    }
}
