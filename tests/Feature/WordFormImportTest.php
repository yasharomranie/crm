<?php

namespace Tests\Feature;

use App\Domain\Forms\WordFormImporter;
use App\Enums\FormFieldType;
use App\Filament\Resources\FormTemplates\FormTemplateResource;
use App\Filament\Resources\FormTemplates\Pages\ListFormTemplates;
use App\Models\FormSubmission;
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

    public function test_analyzes_multiple_unpunctuated_labels_tab_leaders_and_explicit_choices(): void
    {
        $docx = $this->wordFile(<<<'XML'
            <w:p><w:r><w:t>نام ........ تاریخ ورود ____ توضیحات …</w:t></w:r></w:p>
            <w:p>
              <w:pPr><w:tabs><w:tab w:val="left" w:pos="1920" w:leader="dot"/><w:tab w:val="left" w:pos="3840" w:leader="underscore"/></w:tabs></w:pPr>
              <w:r><w:t>موقعیت مکانی</w:t><w:tab/><w:t>فایل پیوست</w:t><w:tab/></w:r>
            </w:p>
            <w:p><w:r><w:t>انتخاب پیمانکار ....</w:t></w:r></w:p>
            <w:p><w:r><w:t>وضعیت (انتخاب تکی): ☐ فعال ☐ غیرفعال</w:t></w:r></w:p>
            <w:p><w:r><w:t>استان (لیست کشویی): تهران | البرز</w:t></w:r></w:p>
            XML);

        $draft = app(WordFormImporter::class)->analyze($docx->getRealPath(), $docx->getClientOriginalName());

        $this->assertSame([
            'نام', 'تاریخ ورود', 'توضیحات', 'موقعیت مکانی', 'فایل پیوست', 'انتخاب پیمانکار', 'وضعیت', 'استان',
        ], array_column($draft['fields'], 'label'));
        $this->assertSame([
            FormFieldType::Text, FormFieldType::DateJalali, FormFieldType::Textarea, FormFieldType::Gps,
            FormFieldType::File, FormFieldType::Contractor, FormFieldType::Radio, FormFieldType::Select,
        ], array_column($draft['fields'], 'field_type'));
        $this->assertSame(['option_1' => 'فعال', 'option_2' => 'غیرفعال'], $draft['fields'][6]['options']);
        $this->assertSame(['option_1' => 'تهران', 'option_2' => 'البرز'], $draft['fields'][7]['options']);
        $this->assertSame([], $draft['warnings']);
        $this->assertDatabaseCount('form_templates', 0);
    }

    public function test_task_intent_and_numbered_rows_are_classified_without_changing_fixed_tables(): void
    {
        $docx = $this->wordFile(<<<'XML'
            <w:p><w:r><w:t>جدول مصوبات:</w:t></w:r></w:p>
            <w:tbl>
              <w:tr><w:tc><w:p><w:r><w:t>ردیف</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>شرح</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>مسئول اجرا</w:t></w:r></w:p></w:tc></w:tr>
              <w:tr><w:tc><w:p><w:r><w:t>۱</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc></w:tr>
              <w:tr><w:tc><w:p><w:r><w:t>۲</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc></w:tr>
            </w:tbl>
            <w:tbl>
              <w:tr><w:tc><w:p><w:r><w:t>عنوان</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>مقدار</w:t></w:r></w:p></w:tc></w:tr>
              <w:tr><w:tc><w:p><w:r><w:t>مقدار ثابت</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc></w:tr>
            </w:tbl>
            XML);

        $importer = app(WordFormImporter::class);
        $draft = $importer->analyze($docx->getRealPath(), 'minutes.docx');

        $this->assertSame('task_table', $draft['tables'][2]['proposed_type']);
        $this->assertSame(['skip', 'table', 'task_table'], $draft['tables'][2]['allowed_types']);
        $this->assertStringContainsString('مسئول اجرا', $draft['tables'][2]['label']);
        $this->assertSame('skip', $draft['tables'][3]['proposed_type']);
        $this->assertSame(['skip'], $draft['tables'][3]['allowed_types']);
        $this->assertSame([FormFieldType::TaskTable], array_column($draft['fields'], 'field_type'));
        $this->assertStringContainsString('<td>مقدار ثابت</td>', $draft['document_template']);

        $result = $importer->import($docx->getRealPath(), 'minutes.docx', User::factory()->create()->id, [2 => 'table']);
        $field = $result['template']->fields()->sole();

        $this->assertSame(FormFieldType::Table, $field->field_type);
        $this->assertSame(['شرح', 'مسئول اجرا'], array_column($field->table_columns, 'label'));
        $this->assertSame(2, $field->table_default_rows);
    }

    public function test_a_fixed_table_cannot_be_forced_into_creating_tasks(): void
    {
        $docx = $this->wordFile(<<<'XML'
            <w:tbl>
              <w:tr><w:tc><w:p><w:r><w:t>شرح وظیفه</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>مسئول</w:t></w:r></w:p></w:tc></w:tr>
              <w:tr><w:tc><w:p><w:r><w:t>مقدار ثابت</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc></w:tr>
            </w:tbl>
            XML);

        $this->expectException(\InvalidArgumentException::class);

        app(WordFormImporter::class)->import($docx->getRealPath(), 'form.docx', User::factory()->create()->id, [1 => 'task_table']);
    }

    public function test_word_textboxes_use_one_compatible_representation_and_keep_distinct_inputs(): void
    {
        $docx = $this->wordFile(<<<'XML'
            <w:p><w:r><w:t xml:space="preserve">"صورتجلسه آزمایشی"     تاریخ جلسه: ....   شماره: ....</w:t></w:r></w:p>
            <w:p>
              <w:r>
                <mc:AlternateContent xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006" xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape">
                  <mc:Choice Requires="wps"><w:drawing><w:txbxContent>
                    <w:p><w:r><w:t>بررسی تجهیزات </w:t><w:sym w:font="Wingdings 2" w:char="F0A3"/><w:t> آب وصل است ☐ دوربین روشن است □ گزارش خرابی: ..........</w:t></w:r></w:p>
                    <w:p><w:r><w:t>....................</w:t></w:r></w:p>
                  </w:txbxContent></w:drawing></mc:Choice>
                  <mc:Fallback><w:pict><w:txbxContent>
                    <w:p><w:r><w:t>بررسی تجهیزات </w:t><w:sym w:font="Wingdings 2" w:char="F0A3"/><w:t> آب وصل است ☐ دوربین روشن است □ گزارش خرابی: ..........</w:t></w:r></w:p>
                  </w:txbxContent></w:pict></mc:Fallback>
                </mc:AlternateContent>
              </w:r>
            </w:p>
            <w:p><w:r><w:t xml:space="preserve">پیگیری شود.   نام و امضاء دبیر: ..........   نام و امضاء مسئول: ..........</w:t></w:r></w:p>
            XML);

        $draft = app(WordFormImporter::class)->analyze($docx->getRealPath(), 'test.docx');

        $this->assertSame('صورتجلسه آزمایشی', $draft['title']);
        $this->assertSame([
            'تاریخ جلسه', 'شماره', 'بررسی تجهیزات', 'آب وصل است', 'دوربین روشن است', 'گزارش خرابی', 'نام و امضاء دبیر', 'نام و امضاء مسئول',
        ], array_column($draft['fields'], 'label'));
        $this->assertSame([
            FormFieldType::DateJalali, FormFieldType::Text, FormFieldType::Checkbox, FormFieldType::Checkbox,
            FormFieldType::Checkbox, FormFieldType::Text, FormFieldType::Signature, FormFieldType::Signature,
        ], array_column($draft['fields'], 'field_type'));
        $this->assertSame(1, substr_count($draft['document_template'], 'بررسی تجهیزات'));
        $this->assertStringNotContainsString('....', $draft['document_template']);
        $this->assertSame([], $draft['candidates']);
        $this->assertSame([], $draft['warnings']);
    }

    public function test_word_task_table_identifies_weekly_agenda_and_explicitly_reports_column_mapping(): void
    {
        $docx = $this->wordFile(<<<'XML'
            <w:p><w:r><w:t>موارد مربوط به جلسه -دستور کارهای هفته جاری و جدید : ثابت</w:t></w:r></w:p>
            <w:tbl>
              <w:tr>
                <w:tc><w:p><w:r><w:t>ردیف</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>شرح</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>مسئول اجرا</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>شروع</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>پایان</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>توضیحات و درجه اولویت</w:t></w:r></w:p></w:tc>
              </w:tr>
              <w:tr><w:tc><w:p><w:r><w:t>۱</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc></w:tr>
            </w:tbl>
            XML);

        $importer = app(WordFormImporter::class);
        $draft = $importer->analyze($docx->getRealPath(), 'test.docx');
        $this->assertSame('task_table', $draft['tables'][2]['proposed_type']);
        $this->assertContains('table', $draft['tables'][2]['allowed_types']);
        $this->assertStringContainsString('فیلد «شروع» ندارد', $draft['tables'][2]['reason']);
        $this->assertStringContainsString('«پایان» به «مهلت»', $draft['tables'][2]['reason']);
        $this->assertStringContainsString('«توضیح» و «اولویت»', $draft['tables'][2]['reason']);

        $template = $importer->import($docx->getRealPath(), 'test.docx', User::factory()->create()->id)['template'];

        $this->assertFalse($template->is_active);
        $this->assertSame(FormFieldType::TaskTable, $template->fields()->sole()->field_type);
        $this->assertStringContainsString('فیلد «شروع» ندارد', $template->description);
        $this->assertDatabaseCount('tasks', 0);

        $ordinary = $importer->analyze($docx->getRealPath(), 'test.docx', [2 => 'table']);
        $this->assertSame(['شروع', 'پایان'], array_slice(array_column($ordinary['fields'][0]['table_columns'], 'label'), 2, 2));
        $this->assertSame(['date_jalali', 'date_jalali'], array_slice(array_column($ordinary['fields'][0]['table_columns'], 'type'), 2, 2));
    }

    public function test_fixed_label_matrix_creates_typed_fields_and_merges_values_into_their_cells(): void
    {
        $docx = $this->fixedGridWordFile();
        $importer = app(WordFormImporter::class);
        $draft = $importer->analyze($docx->getRealPath(), 'test.docx');

        $this->assertSame('fixed_grid', $draft['tables'][2]['proposed_type']);
        $this->assertSame(['skip', 'fixed_grid'], $draft['tables'][2]['allowed_types']);
        $this->assertSame(['موضوع', 'دوره اول ...', 'دوره دوم', 'توضیحات: علت تغییر'], $draft['tables'][2]['grid']['headers']);
        $this->assertSame([
            'label' => 'بیشترین تعداد بازدید — دوره اول',
            'value' => '……',
            'id' => '2:0:1',
            'type' => 'number',
        ], $draft['tables'][2]['grid']['rows'][0][1]);
        $this->assertNull($draft['tables'][2]['grid']['rows'][1][2]['id']);
        $this->assertSame('ثابت', $draft['tables'][2]['grid']['rows'][1][2]['value']);

        $template = $importer->import(
            $docx->getRealPath(),
            'test.docx',
            User::factory()->create()->id,
            gridOverrides: ['2:0:2' => 'text', '2:1:3' => 'skip'],
        )['template'];

        $this->assertFalse($template->is_active);
        $fields = $template->fields;
        $this->assertSame([
            FormFieldType::Text, FormFieldType::Number, FormFieldType::Text, FormFieldType::Textarea, FormFieldType::Number,
        ], $fields->pluck('field_type')->all());
        $this->assertStringContainsString('<td>تعداد پست</td><td>{{field_5}}</td><td>ثابت</td><td></td>', $template->document_template);

        $submission = FormSubmission::factory()->for($template, 'formTemplate')->create();
        $submission->values()->create(['form_field_id' => $fields[1]->id, 'value_number' => 12]);
        $submission->values()->create(['form_field_id' => $fields[3]->id, 'value_text' => 'توضیح <آزمایشی>']);

        $this->assertStringContainsString(
            '<td>بیشترین تعداد بازدید</td><td>۱۲.۰۰۰۰</td><td>..........</td><td>توضیح &lt;آزمایشی&gt;</td>',
            $submission->mergedDocumentBody(),
        );
    }

    public function test_fixed_matrix_can_be_kept_static_and_fixed_cells_cannot_be_overridden(): void
    {
        $docx = $this->fixedGridWordFile();
        $importer = app(WordFormImporter::class);

        $draft = $importer->analyze($docx->getRealPath(), 'test.docx', [2 => 'skip']);

        $this->assertSame([FormFieldType::Text], array_column($draft['fields'], 'field_type'));
        $this->assertStringContainsString('<td>تعداد پست</td><td></td><td>ثابت</td><td></td>', $draft['document_template']);

        $this->expectException(\InvalidArgumentException::class);

        $importer->import($docx->getRealPath(), 'test.docx', User::factory()->create()->id, gridOverrides: ['2:1:2' => 'number']);
    }

    private function fixedGridWordFile(): UploadedFile
    {
        return $this->wordFile(<<<'XML'
            <w:p><w:r><w:t>مسئول: ....</w:t></w:r></w:p>
            <w:tbl>
              <w:tr>
                <w:tc><w:p><w:r><w:t>موضوع</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>دوره اول ...</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>دوره دوم</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>توضیحات: علت تغییر</w:t></w:r></w:p></w:tc>
              </w:tr>
              <w:tr>
                <w:tc><w:p><w:r><w:t>بیشترین تعداد بازدید</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>……</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc><w:tc><w:p/></w:tc>
              </w:tr>
              <w:tr>
                <w:tc><w:p><w:r><w:t>تعداد پست</w:t></w:r></w:p></w:tc>
                <w:tc><w:p/></w:tc><w:tc><w:p><w:r><w:t>ثابت</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc>
              </w:tr>
            </w:tbl>
            XML);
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
