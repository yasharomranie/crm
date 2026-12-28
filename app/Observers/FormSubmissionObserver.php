<?php

namespace App\Observers;

use App\Domain\Forms\FormTaskGenerator;
use App\Domain\ManagementSecretariat\CommissionAgenda;
use Illuminate\Support\Facades\Schema;
use App\Enums\FormSubmissionStatus;
use App\Models\FormSubmission;

/**
 * When a submission reaches its final Approved state - whether that happens
 * instantly (no workflow, see FormSubmission::submit()) or after a
 * multi-step approval finishes (see WorkflowInstance::act()), both paths just
 * update() the submission's status, so this single hook covers either one:
 * it is archived into "مدیریت اسناد" and the rows of its «جدول وظیفه‌ساز»
 * become tasks. A submission rejected or cancelled afterwards cancels the
 * tasks still open.
 */
class FormSubmissionObserver
{
    public function updated(FormSubmission $submission): void
    {
        if (! $submission->wasChanged('status')) {
            return;
        }

        if ($submission->status === FormSubmissionStatus::Approved) {
            $submission->archive();

            $this->safely(fn () => FormTaskGenerator::createFor($submission));
            if (Schema::hasTable('secretariat_agenda_entries')) {
                $this->safely(fn () => app(CommissionAgenda::class)->finalizeApproved($submission));
            }

            return;
        }

        if (in_array($submission->status, [FormSubmissionStatus::Rejected, FormSubmissionStatus::Cancelled], true)) {
            $this->safely(fn () => FormTaskGenerator::cancelFor($submission));
            if (Schema::hasTable('secretariat_agenda_entries')) {
                $this->safely(fn () => app(CommissionAgenda::class)->requeueCancelled($submission));
            }
        }
    }

    /**
     * Making tasks must never block the approval itself: a failure is
     * reported and the submission stays approved.
     */
    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
