<?php

namespace App\Filament\Support;

use App\Enums\FormFieldType;
use App\Enums\TableColumnType;
use App\Domain\Forms\TaskTableRows;
use App\Enums\TaskPriority;
use App\Models\Contractor;
use App\Models\FormField;
use App\Models\User;
use App\Support\IranianIdentity;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Illuminate\Support\Str;

/**
 * Turns an admin-authored FormField (config/access-control.php's
 * "form-templates" module never touches this - it lives in
 * FormTemplateResource's Fields relation manager) into the matching live
 * Filament form component, so any form a template designer builds can
 * actually be filled in.
 */
class DynamicFormFieldBuilder
{
    public static function make(FormField $field, bool $preview = false): Field
    {
        $component = match ($field->field_type) {
            FormFieldType::Text => TextInput::make($field->field_key),
            FormFieldType::Textarea => Textarea::make($field->field_key),
            FormFieldType::Number => TextInput::make($field->field_key)->numeric(),
            FormFieldType::DateJalali => DatePicker::make($field->field_key)
                ->jalali()
                ->displayFormat('Y/m/d'),
            FormFieldType::Select => Select::make($field->field_key)
                ->options($field->options ?? [])
                ->native(false),
            FormFieldType::Radio => Radio::make($field->field_key)->options($field->options ?? []),
            FormFieldType::Checkbox => Checkbox::make($field->field_key),
            // No ->disk()/->visibility() here: this stores through the
            // app's default disk (config/filesystems.php - 'local' in dev,
            // a private Cloud Object Storage bucket in production), which
            // is required for uploads to actually survive a deploy/scale
            // event there. Passing an explicit disk name defeats that -
            // see FormSubmissionFileController for the download side of
            // this same fix.
            FormFieldType::File => FileUpload::make($field->field_key)
                ->directory('form-submissions'),
            FormFieldType::Signature => ViewField::make($field->field_key)
                ->view('filament.forms.signature-pad'),
            FormFieldType::Gps => ViewField::make($field->field_key)
                ->view('filament.forms.gps-picker'),
            // Mirrors a physical paper form's own repeating table (e.g. a
            // 16-row "معوقات اجاره" grid) instead of forcing an admin to
            // fake it with dozens of individually-numbered flat fields -
            // ->table() renders it as an actual spreadsheet-like grid, one
            // column per entry in table_columns, rather than the
            // stacked card layout a plain Repeater defaults to.
            FormFieldType::Table => static::buildTableRepeater($field),
            FormFieldType::Contractor => static::buildContractorSelect($field),
            FormFieldType::TaskTable => static::buildTaskTable($field),
        };

        return $component
            ->label($field->label)
            ->required((bool) $field->is_required)
            ->disabled($preview && in_array($field->field_type, [FormFieldType::File, FormFieldType::Gps], true))
            ->rules($field->validation_rules ?? [])
            ->columnSpanFull();
    }

    /**
     * "انتخاب پیمانکار": a searchable pick from the contractor registry,
     * limited to the active contractors of the form's own company (taken
     * from the template's department) plus the shared ones. The state is the
     * contractor's id; valueColumns() turns it into id + a snapshot of its
     * details when the form is saved.
     */
    private static function buildContractorSelect(FormField $field): Select
    {
        $companyId = $field->formTemplate?->department?->company_id;
        $available = fn () => Contractor::query()->active()->availableTo($companyId ? (int) $companyId : null);

        return Select::make($field->field_key)
            ->searchable()
            ->native(false)
            ->options(fn (): array => $available()->orderBy('name')->limit(50)->pluck('name', 'id')->all())
            ->getSearchResultsUsing(fn (string $search): array => $available()
                ->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('national_id', 'like', '%'.(IranianIdentity::digits($search) ?? $search).'%'))
                ->orderBy('name')
                ->limit(50)
                ->pluck('name', 'id')
                ->all())
            ->getOptionLabelUsing(fn ($value): ?string => Contractor::withTrashed()->find($value)?->name)
            ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($available): void {
                if (filled($value) && ! $available()->whereKey($value)->exists()) {
                    $fail('این پیمانکار دیگر در فهرست پیمانکاران این شرکت در دسترس نیست.');
                }
            }])
            ->placeholder('جستجوی نام یا شناسهٔ ملی پیمانکار...');
    }

    /**
     * «جدول وظیفه‌ساز»: a repeatable list of action items. Each row is
     * شرح + مسئول (a registered, active user) + مهلت + اولویت + توضیح, with a
     * hidden stable row_id that later ties the row to its task. Rows without a
     * title are dropped on save; a row needs a مسئول, so no task is ever
     * without an owner.
     */
    private static function buildTaskTable(FormField $field): Repeater
    {
        return Repeater::make($field->field_key)
            ->schema([
                Hidden::make('row_id')->default(fn (): string => (string) Str::uuid()),
                TextInput::make('title')->label('شرح (مصوبه / وظیفه)')->required()->maxLength(500)->columnSpanFull(),
                Select::make('assigned_to')
                    ->label('مسئول')
                    ->required()
                    ->searchable()
                    ->native(false)
                    ->options(fn (): array => User::query()->where('is_active', true)->orderBy('name')->limit(200)->pluck('name', 'id')->all())
                    ->getSearchResultsUsing(fn (string $search): array => User::query()->where('is_active', true)->where('name', 'like', "%{$search}%")->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn ($value): ?string => User::query()->find($value)?->name)
                    ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (filled($value) && ! User::query()->where('is_active', true)->whereKey($value)->exists()) {
                            $fail('این کاربر در سیستم فعال نیست؛ مسئول را از فهرست انتخاب کنید.');
                        }
                    }]),
                DatePicker::make('due_date')->label('مهلت')->jalali()->displayFormat('Y/m/d'),
                Select::make('priority')->label('اولویت')->options(TaskPriority::class)->default(TaskPriority::Neither->value)->native(false),
                TextInput::make('note')->label('توضیح')->maxLength(1000)->columnSpanFull(),
            ])
            ->columns(3)
            ->defaultItems(0)
            ->maxItems(TaskTableRows::MAX_ROWS)
            ->addActionLabel('افزودن ردیف')
            ->reorderable(false)
            ->itemLabel(fn (array $state): ?string => filled($state['title'] ?? null) ? $state['title'] : null);
    }

    /**
     * @return array<int, array{key: string, label: string, type: TableColumnType}>
     */
    private static function tableColumns(FormField $field): array
    {
        return collect($field->table_columns ?? [])
            ->map(fn (array $column) => [
                'key' => $column['key'],
                'label' => $column['label'],
                'type' => TableColumnType::from($column['type'] ?? TableColumnType::Text->value),
            ])
            ->all();
    }

    private static function buildTableRepeater(FormField $field): Repeater
    {
        $columns = static::tableColumns($field);

        return Repeater::make($field->field_key)
            ->table(array_map(fn (array $column) => TableColumn::make($column['label']), $columns))
            // Each input gets its column's label explicitly: on narrow screens
            // the table collapses to stacked fields, which would otherwise show
            // the humanized column key (English) instead of the heading.
            ->schema(array_map(fn (array $column) => match ($column['type']) {
                TableColumnType::Number => TextInput::make($column['key'])->label($column['label'])->numeric(),
                TableColumnType::DateJalali => DatePicker::make($column['key'])->label($column['label'])->jalali()->displayFormat('Y/m/d'),
                TableColumnType::Text => TextInput::make($column['key'])->label($column['label']),
            }, $columns))
            ->defaultItems((int) ($field->table_default_rows ?? 0))
            ->addActionLabel('افزودن ردیف')
            ->reorderable(false);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function contractorValue(mixed $submitted): ?array
    {
        $contractor = filled($submitted) ? Contractor::withTrashed()->find((int) $submitted) : null;

        return $contractor ? ['id' => $contractor->id] + $contractor->snapshot() : null;
    }

    /**
     * Splits one submitted value into the correctly typed column(s) for a
     * FormSubmissionValue row - the mirror image of make() above.
     *
     * @return array<string, mixed>
     */
    public static function valueColumns(FormField $field, mixed $submitted): array
    {
        return match ($field->field_type) {
            FormFieldType::Number => ['value_number' => $submitted],
            FormFieldType::DateJalali => ['value_date' => $submitted],
            FormFieldType::Checkbox => ['value_json' => (bool) $submitted],
            FormFieldType::Gps => ['value_json' => is_string($submitted) ? json_decode($submitted, true) : $submitted],
            FormFieldType::File => ['file_path' => $submitted],
            // array_values(): a Repeater's raw state is keyed by internal
            // item UUIDs that mean nothing once detached from the live
            // component - stored as a plain sequential array of rows
            // instead, which is also what every reader (the merged
            // document, print/word exports, the detail view) expects to
            // foreach() over.
            FormFieldType::Table => ['value_json' => array_values($submitted ?? [])],
            // The contractor's id plus a copy of its details as they are right now: a later edit of the contractor must never rewrite a form that was already submitted.
            FormFieldType::Contractor => ['value_json' => static::contractorValue($submitted)],
            FormFieldType::TaskTable => ['value_json' => TaskTableRows::normalize($submitted)],
            default => ['value_text' => $submitted],
        };
    }
}
