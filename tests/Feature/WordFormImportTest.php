<?php

namespace Tests\Feature;

use App\Enums\FormFieldType;
use App\Filament\Resources\FormTemplates\FormTemplateResource;
use App\Filament\Resources\FormTemplates\Pages\ListFormTemplates;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class WordFormImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_word_upload_creates_an_inactive_dynamic_form(): void
    {
        $user = User::factory()->create();

        $docx = $this->wordFile(<<<'XML'
            <w:p><w:pPr><w:pStyle w:val="Title"/></w:pPr><w:r><w:t>فرم درخواست</w:t></w:r></w:p>
            <w:p><w:r><w:t>نام متقاضی*: … | تاریخ درخواست: ....</w:t></w:r></w:p>
            <w:p><w:r><w:t>شرح درخواست: ____</w:t></w:r></w:p>
            <w:p><w:r><w:t>متن ثابت &lt;script&gt; و {{not_a_merge_tag}}</w:t></w:r></w:p>
            <w:tbl>
              <w:tr><w:tc><w:p><w:r><w:t>شرح</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>تعداد</w:t></w:r></w:p></w:tc></w:tr>
              <w:tr><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc></w:tr>
            </w:tbl>
            <w:p><w:r><w:t>☐ گزینهٔ اول ☐ گزینهٔ دوم</w:t></w:r></w:p>
            <w:sectPr><w:headerReference w:type="default"/></w:sectPr>
            XML);

        $page = Livewire::actingAs($user)
            ->test(ListFormTemplates::class)
            ->callAction('importWord', data: ['document' => $docx])
            ->assertHasNoFormErrors()
            ->assertNotified('قالب فرم از Word ساخته شد.');

        $template = FormTemplate::query()->sole();
        $fields = $template->fields;

        $page->assertRedirect(FormTemplateResource::getUrl('edit', ['record' => $template]));
        $this->assertSame('فرم درخواست', $template->title);
        $this->assertSame($user->id, $template->created_by);
        $this->assertFalse($template->is_active);
        $this->assertSame(['نام متقاضی', 'تاریخ درخواست', 'شرح درخواست', 'جدول بخش 5'], $fields->pluck('label')->all());
        $this->assertSame([
            FormFieldType::Text,
            FormFieldType::DateJalali,
            FormFieldType::Textarea,
            FormFieldType::Table,
        ], $fields->pluck('field_type')->all());
        $this->assertTrue($fields[0]->is_required);
        $this->assertFalse($fields[1]->is_required);
        $this->assertSame(1, $fields[3]->table_default_rows);
        $this->assertSame(['text', 'number'], array_column($fields[3]->table_columns, 'type'));
        $this->assertStringContainsString('گزینه‌های بخش 6', $template->description);
        $this->assertStringContainsString('سربرگ و پابرگ', $template->description);
        $this->assertStringContainsString('&lt;script&gt;', $template->document_template);
        $this->assertStringNotContainsString('{{not_a_merge_tag}}', $template->document_template);

        foreach ($fields as $field) {
            $this->assertStringContainsString('{{'.$field->field_key.'}}', $template->document_template);
        }
    }

    public function test_a_word_document_without_detectable_fields_creates_no_template(): void
    {
        $docx = $this->wordFile('<w:p><w:r><w:t>متن ساده</w:t></w:r></w:p>');

        Livewire::actingAs(User::factory()->create())
            ->test(ListFormTemplates::class)
            ->callAction('importWord', data: ['document' => $docx])
            ->assertNotified('هیچ فیلد قابل تبدیل پیدا نشد. عنوان ورودی‌ها را کنار جای خالی بنویسید (مثلاً «نام: …»).');

        $this->assertDatabaseCount('form_templates', 0);
        $this->assertDatabaseCount('form_fields', 0);
    }

    public function test_malformed_word_xml_is_rejected_without_creating_a_template(): void
    {
        $docx = $this->wordFile('<w:p><w:r><w:t>نام: …');

        Livewire::actingAs(User::factory()->create())
            ->test(ListFormTemplates::class)
            ->callAction('importWord', data: ['document' => $docx])
            ->assertNotified('ساختار داخلی فایل Word معتبر نیست.');

        $this->assertDatabaseCount('form_templates', 0);
        $this->assertDatabaseCount('form_fields', 0);
    }

    public function test_an_account_with_read_only_access_cannot_import(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'form-template-reader']);
        $role->givePermissionTo(Permission::findOrCreate('form-templates.view_any'));
        $user->assignRole($role);

        Livewire::actingAs($user)
            ->test(ListFormTemplates::class)
            ->assertActionHidden('importWord');

        $this->assertDatabaseCount('form_templates', 0);
    }

    private function wordFile(string $body): UploadedFile
    {
        $temporaryFile = tmpfile();
        $path = stream_get_meta_data($temporaryFile)['uri'];
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>');
        $zip->close();

        try {
            return UploadedFile::fake()->createWithContent('form.docx', file_get_contents($path));
        } finally {
            fclose($temporaryFile);
        }
    }
}
