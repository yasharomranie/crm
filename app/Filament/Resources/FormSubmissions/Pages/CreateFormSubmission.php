<?php

namespace App\Filament\Resources\FormSubmissions\Pages;

use App\Domain\Forms\FormSubmissionDraft;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Support\DynamicFormFieldBuilder;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

class CreateFormSubmission extends CreateRecord
{
    protected static string $resource = FormSubmissionResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * The draft ("پیش‌نویس") this form is saving into, once there is one.
     * Set when a saved draft is reopened (?draft=ID) or after the first
     * manual/automatic save, so later saves update it instead of creating
     * another.
     */
    public ?int $draftId = null;

    /** Shown under the form: when the draft was last saved. */
    public string $draftStatusText = '';

    /** Fingerprint of the form at the last save - autosave skips unchanged forms. */
    public string $draftFingerprint = '';

    public function mount(): void
    {
        parent::mount();

        $requestedDraftId = request()->integer('draft');

        if ($requestedDraftId) {
            $this->loadDraft($requestedDraftId);
        }
    }

    protected function loadDraft(int $draftId): void
    {
        $draft = $this->ownDraftQuery()->with(['formTemplate.generalFields', 'values'])->find($draftId);

        if (! $draft) {
            Notification::make()->title('این پیش‌نویس پیدا نشد (شاید ثبت یا حذف شده است).')->danger()->send();

            $this->redirect(static::getResource()::getUrl('index'));

            return;
        }

        $this->draftId = $draft->id;
        $this->fillFormFromDraft($draft);
        $this->draftStatusText = "ادامهٔ پیش‌نویس {$draft->reference_code}";
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<FormSubmission>
     */
    protected function ownDraftQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return FormSubmission::query()->unsubmittedDrafts()->where('submitted_by', Auth::id());
    }

    protected function fillFormFromDraft(FormSubmission $draft): void
    {
        $this->form->fill(FormSubmissionDraft::stateFor($draft));
        $this->draftFingerprint = FormSubmissionDraft::fingerprint($this->data ?? []);
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            Action::make('saveDraft')
                ->label('ذخیره پیش‌نویس')
                ->color('gray')
                ->action(fn () => $this->saveDraft()),
            $this->getCancelFormAction(),
        ];
    }

    /**
     * The "ذخیره پیش‌نویس" button: saves everything, files included, with no
     * validation - a half-filled form is the whole point of a draft.
     */
    public function saveDraft(): void
    {
        if ($this->persistDraft(includeFiles: true)) {
            Notification::make()->title('پیش‌نویس ذخیره شد؛ از «پیش‌نویس‌های من» می‌توانید ادامه بدهید.')->success()->send();
        }
    }

    /**
     * Called by the form's one-minute poll (see filament/forms/draft-autosave).
     * Silent: no notification, and a form with no answers or no change since
     * the last save does nothing.
     */
    public function autosaveDraft(): void
    {
        $this->persistDraft(includeFiles: false, automatic: true);
    }

    protected function persistDraft(bool $includeFiles, bool $automatic = false): bool
    {
        $state = $this->data ?? [];
        $template = filled($state['form_template_id'] ?? null)
            ? FormTemplate::query()->with('generalFields')->find($state['form_template_id'])
            : null;

        if (! $template) {
            if (! $automatic) {
                Notification::make()->title('اول نوع فرم را انتخاب کنید.')->warning()->send();
            }

            return false;
        }

        $fingerprint = FormSubmissionDraft::fingerprint($state);

        if ($automatic && (! FormSubmissionDraft::hasContent($template, $state) || $fingerprint === $this->draftFingerprint)) {
            return false;
        }

        $draft = FormSubmissionDraft::save(
            $template,
            Auth::user(),
            $state,
            $this->draftId ? $this->ownDraftQuery()->find($this->draftId) : null,
            $includeFiles,
        );

        $this->draftId = $draft->id;

        if ($includeFiles) {
            // Reload from what was stored, so freshly uploaded files show up
            // as saved attachments instead of pending uploads.
            $this->fillFormFromDraft($draft->load(['formTemplate.generalFields', 'values']));
        } else {
            $this->draftFingerprint = $fingerprint;
        }

        $this->draftStatusText = 'پیش‌نویس '.($automatic ? 'خودکار ' : '').'ذخیره شد، ساعت '.Number::toPersian(now()->format('H:i'));

        return true;
    }

    /**
     * $data is a flat mix of "form_template_id" plus every dynamic field's
     * own key (the Group wrapper in FormSubmissionForm adds no state
     * namespace). Split it into the FormSubmission's own columns and one
     * FormSubmissionValue row per template field, then kick off the
     * workflow. When the form was being written as a draft, that draft
     * becomes the submission instead of a second record being created.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $template = FormTemplate::query()->findOrFail($data['form_template_id']);

        return DB::transaction(function () use ($data, $template) {
            $draft = $this->draftId ? $this->ownDraftQuery()->find($this->draftId) : null;

            if ($draft) {
                $submission = FormSubmissionDraft::save($template, Auth::user(), $data, $draft);
                $submission->update(['submitted_at' => now()]);
            } else {
                $submission = FormSubmission::create([
                    'form_template_id' => $template->id,
                    'form_template_version' => $template->version,
                    'submitted_by' => Auth::id(),
                    'department_id' => $template->department_id,
                    'submitted_at' => now(),
                ]);

                foreach ($template->generalFields as $field) {
                    if (! array_key_exists($field->field_key, $data)) {
                        continue;
                    }

                    $value = $data[$field->field_key];

                    // blank() (not a plain === null/'' check): a Table field
                    // with no rows added submits as [], which needs skipping
                    // here exactly like an untouched text field would.
                    if (blank($value)) {
                        continue;
                    }

                    $submission->values()->create([
                        'form_field_id' => $field->id,
                        ...DynamicFormFieldBuilder::valueColumns($field, $value),
                    ]);
                }
            }

            $submission->load('values.formField');
            $submission->submit();

            return $submission;
        });
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
