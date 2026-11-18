<?php

namespace App\Filament\Resources\FormTemplates\Schemas;

use App\Enums\FormFieldType;
use App\Filament\Support\FieldHelp;
use App\Models\Contractor;
use App\Models\FormTemplate;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class FormTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('عنوان فرم')
                    ->required()
                    ->maxLength(255)
                    ->hintAction(FieldHelp::make('form-templates.title')),
                Textarea::make('description')
                    ->label('توضیحات')
                    ->columnSpanFull()
                    ->hintAction(FieldHelp::make('form-templates.description')),
                Select::make('department_id')
                    ->label('دپارتمان مسئول')
                    ->relationship('department', 'name')
                    ->searchable()
                    ->preload()
                    ->hintAction(FieldHelp::make('form-templates.department_id')),
                Select::make('workflow_definition_id')
                    ->label('گردش‌کار تأیید (اختیاری)')
                    ->relationship('workflowDefinition', 'name')
                    ->searchable()
                    ->preload()
                    ->helperText('اگر انتخاب نشود، این فرم بدون نیاز به تأیید مستقیماً ثبت می‌شود.')
                    ->hintAction(FieldHelp::make('form-templates.workflow_definition_id')),
                Toggle::make('is_active')
                    ->label('فعال')
                    ->default(true)
                    ->hintAction(FieldHelp::make('form-templates.is_active')),
                RichEditor::make('document_template')
                    ->label('متن سند (اختیاری)')
                    ->columnSpanFull()
                    // Filament's built-in "merge tags" picker: typing "{{"
                    // (or clicking the "تگ‌های ادغام" toolbar button) opens a
                    // searchable dropdown of these field-key => label pairs
                    // and inserts a proper merge-tag chip - no custom JS
                    // needed. FormSubmission::mergedDocumentBody() knows how
                    // to resolve both this chip format and plain {{key}}
                    // text typed by hand.
                    ->mergeTags(fn (?FormTemplate $record) => static::documentMergeTags($record))
                    ->helperText(fn (?FormTemplate $record) => filled($record?->fields)
                        ? 'برای وارد کردن مقدار یک فیلد، در متن عبارت {{ را تایپ کنید (یا از دکمهٔ «تگ‌های ادغام» در نوار ابزار استفاده کنید) و از لیست، فیلد موردنظر را انتخاب کنید. برای فیلد «انتخاب پیمانکار» مشخصات او (نام، شناسهٔ ملی، نماینده، نشانی، شبا و...) هم جداگانه در لیست هست، مثلاً {{contractor.national_id}}.'
                        : 'برای استفاده از این بخش، ابتدا فیلدهای فرم را در تب «فیلدهای فرم» بسازید (بعد از ذخیرهٔ اولیهٔ این فرم)، سپس این صفحه را دوباره باز کنید تا فیلدها برای انتخاب در دسترس باشند.')
                    ->hintAction(FieldHelp::make('form-templates.document_template')),
            ]);
    }

    /**
     * Every {{...}} the document text can use: each field's own answer, plus -
     * for every "انتخاب پیمانکار" field - one tag per contractor detail
     * (e.g. {{contractor.national_id}}).
     *
     * @return array<string, string>
     */
    public static function documentMergeTags(?FormTemplate $record): array
    {
        $tags = [];

        foreach ($record?->fields ?? [] as $field) {
            $tags[$field->field_key] = $field->label;

            if ($field->field_type === FormFieldType::Contractor) {
                foreach (Contractor::MERGE_PROPERTIES as $property => $label) {
                    $tags["{$field->field_key}.{$property}"] = "{$field->label} - {$label}";
                }
            }
        }

        return $tags;
    }
}
