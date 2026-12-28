<?php

namespace App\Filament\Resources\FormSubmissions\Schemas;

use App\Domain\Forms\FormTaskGenerator;
use App\Enums\FormSubmissionStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\FormSubmission;
use App\Models\Task;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class FormSubmissionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.infolists.form-submission-detail')
                    ->viewData(fn (FormSubmission $record): array => [
                        'completableTasks' => self::completableTasks($record),
                    ]),
                View::make('filament.infolists.secretariat-agenda-summary'),
            ]);
    }

    /**
     * @return array<string, int>
     */
    private static function completableTasks(FormSubmission $submission): array
    {
        if ($submission->status !== FormSubmissionStatus::Approved) {
            return [];
        }

        return FormTaskGenerator::openTasksFor($submission)
            ->where('assigned_to', auth()->id())
            ->get()
            ->filter(fn (Task $task): bool => TaskResource::canEdit($task))
            ->pluck('id', 'source_key')
            ->all();
    }
}
