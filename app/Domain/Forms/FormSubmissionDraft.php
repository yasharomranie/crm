<?php

namespace App\Domain\Forms;

use App\Enums\FormFieldType;
use App\Enums\FormSubmissionStatus;
use App\Filament\Support\DynamicFormFieldBuilder;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\FormSubmissionValue;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Save-and-resume for long forms: a draft is a FormSubmission whose status
 * is Draft and whose submitted_at is still null (a real submission always
 * gets submitted_at on its way in - see CreateFormSubmission - so factories
 * and older rows that are merely "Draft" by status are not mistaken for
 * drafts). Only the template's general fields are stored; fields scoped to
 * a workflow step belong to the approval cycle, never to a draft.
 */
class FormSubmissionDraft
{
    /**
     * Creates or updates $draft with the values in $state (the form's raw
     * state: field_key => value). Blank answers remove their row.
     *
     * $includeFiles false (autosave) leaves File fields untouched when the
     * user has picked a new file - uploading and storing a file on every
     * one-minute tick would pile up duplicates - but keeps an already
     * stored path.
     *
     * @param  array<string, mixed>  $state
     */
    public static function save(FormTemplate $template, User $user, array $state, ?FormSubmission $draft = null, bool $includeFiles = true): FormSubmission
    {
        return DB::transaction(function () use ($template, $user, $state, $draft, $includeFiles) {
            $fields = $template->generalFields;

            if ($draft) {
                $draft->update([
                    'form_template_id' => $template->id,
                    'form_template_version' => $template->version,
                    'department_id' => $template->department_id,
                ]);

                $draft->values()->whereNotIn('form_field_id', $fields->pluck('id'))->delete();
            } else {
                $draft = FormSubmission::create([
                    'form_template_id' => $template->id,
                    'form_template_version' => $template->version,
                    'submitted_by' => $user->id,
                    'department_id' => $template->department_id,
                    'status' => FormSubmissionStatus::Draft,
                    'submitted_at' => null,
                ]);
            }

            foreach ($fields as $field) {
                if (! array_key_exists($field->field_key, $state)) {
                    continue;
                }

                $value = $state[$field->field_key];

                if ($field->field_type === FormFieldType::File) {
                    $value = static::fileValue($value, $includeFiles);

                    if ($value === false) {
                        continue;
                    }
                }

                if (blank($value)) {
                    $draft->values()->where('form_field_id', $field->id)->delete();

                    continue;
                }

                $draft->values()->updateOrCreate(
                    ['form_field_id' => $field->id],
                    array_merge(static::emptyColumns(), DynamicFormFieldBuilder::valueColumns($field, $value)),
                );
            }

            return $draft;
        });
    }

    /**
     * The form's state for resuming $draft: the template plus every general
     * field's key (null when unanswered - the dynamic fields need their
     * state key to exist or Livewire cannot bind them).
     *
     * @return array<string, mixed>
     */
    public static function stateFor(FormSubmission $draft): array
    {
        $draft->loadMissing('formTemplate.generalFields', 'values');

        $state = ['form_template_id' => $draft->form_template_id];

        foreach ($draft->formTemplate->generalFields as $field) {
            $row = $draft->values->firstWhere('form_field_id', $field->id);

            $state[$field->field_key] = $row ? static::stateValue($field, $row) : null;
        }

        return $state;
    }

    /**
     * Whether the user has answered anything yet - an untouched form with
     * only a template picked must not leave an empty draft behind.
     *
     * @param  array<string, mixed>  $state
     */
    public static function hasContent(FormTemplate $template, array $state): bool
    {
        foreach ($template->generalFields as $field) {
            $value = $state[$field->field_key] ?? null;

            if (is_array($value)) {
                $value = array_filter($value, fn ($item) => ! blank(is_array($item) ? array_filter($item, fn ($cell) => ! blank($cell)) : $item));
            }

            if (! blank($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A stable string for "has the form changed since the last save".
     *
     * @param  array<string, mixed>  $state
     */
    public static function fingerprint(array $state): string
    {
        $normalize = function (mixed $value) use (&$normalize) {
            if ($value instanceof TemporaryUploadedFile) {
                return 'upload:'.$value->getFilename();
            }

            if (is_array($value)) {
                return array_map($normalize, $value);
            }

            return is_scalar($value) || $value === null ? $value : (string) json_encode($value);
        };

        return md5((string) json_encode($normalize($state)));
    }

    /**
     * @return string|false|null the stored path, null for "no file", or
     *                           false for "leave this field's row alone".
     */
    private static function fileValue(mixed $value, bool $includeFiles): string|false|null
    {
        if (is_array($value)) {
            $value = array_values($value)[0] ?? null;
        }

        if ($value instanceof TemporaryUploadedFile) {
            return $includeFiles ? $value->store('form-submissions') : false;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Every typed column reset, so a changed answer type (or a changed
     * template) never leaves a stale value behind in another column.
     *
     * @return array<string, null>
     */
    private static function emptyColumns(): array
    {
        return ['value_text' => null, 'value_number' => null, 'value_date' => null, 'value_json' => null, 'file_path' => null];
    }

    private static function stateValue(FormField $field, FormSubmissionValue $row): mixed
    {
        return match ($field->field_type) {
            FormFieldType::Number => $row->value_number !== null ? (string) (0 + $row->value_number) : null,
            FormFieldType::DateJalali => $row->value_date?->format('Y-m-d'),
            FormFieldType::Checkbox => (bool) $row->value_json,
            FormFieldType::Gps => is_array($row->value_json) ? json_encode($row->value_json) : null,
            FormFieldType::File => $row->file_path,
            FormFieldType::Table => is_array($row->value_json) ? $row->value_json : [],
            FormFieldType::Contractor => is_array($row->value_json) ? ($row->value_json['id'] ?? null) : null,
            FormFieldType::TaskTable => is_array($row->value_json) ? $row->value_json : [],
            default => $row->value_text,
        };
    }
}
