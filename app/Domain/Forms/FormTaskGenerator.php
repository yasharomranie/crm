<?php

namespace App\Domain\Forms;

use App\Enums\FormFieldType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\FormSubmission;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Turns the rows of a submission's «جدول وظیفه‌ساز» fields into real tasks in
 * their assignees' panels. Runs when a submission reaches its final
 * Approved state (immediately, for a template with no approval workflow),
 * never for a draft or a pending form. One row makes exactly one task: the
 * row's id is the task's source_key, backed by a unique index, so running it
 * twice changes nothing. The task is the single source of truth afterwards -
 * its status is what the form shows and what reports count.
 */
class FormTaskGenerator
{
    /**
     * @return int how many tasks were created now
     */
    public static function createFor(FormSubmission $submission): int
    {
        $created = 0;

        foreach (static::rowsOf($submission) as $row) {
            $assignee = filled($row['assigned_to'] ?? null) ? User::query()->where('is_active', true)->find($row['assigned_to']) : null;

            // A row without a title or a (still active) registered assignee
            // cannot become a task; the form requires both, so this only
            // happens if the user was deactivated or deleted since.
            if (blank($row['title'] ?? null) || ! $assignee) {
                continue;
            }

            $task = Task::query()->firstOrCreate(
                [
                    'source_type' => FormSubmission::class,
                    'source_id' => $submission->id,
                    'source_key' => $row['row_id'],
                ],
                [
                    'title' => $row['title'],
                    'description' => static::description($submission, $row),
                    'task_type' => TaskType::FromForm,
                    'assigned_to' => $assignee->id,
                    'assigned_by' => $submission->submitted_by,
                    'department_id' => $submission->department_id,
                    'priority' => TaskPriority::tryFrom((string) ($row['priority'] ?? '')) ?? TaskPriority::Neither,
                    'status' => TaskStatus::Todo,
                    'due_at' => filled($row['due_date'] ?? null) ? Carbon::parse($row['due_date'])->endOfDay() : null,
                ],
            );

            $created += $task->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
    }

    /**
     * A submission that was rejected or cancelled after tasks were made from
     * it: its still-open tasks are cancelled; finished ones stay as history.
     *
     * @return int how many tasks were cancelled
     */
    public static function cancelFor(FormSubmission $submission): int
    {
        return static::openTasksFor($submission)
            ->update(['status' => TaskStatus::Cancelled->value]);
    }

    /**
     * The status of every task made from this submission, by row id.
     *
     * @return array<string, TaskStatus>
     */
    public static function statusesFor(FormSubmission $submission): array
    {
        return static::tasksFor($submission)->pluck('status', 'source_key')->all();
    }

    /**
     * @return Builder<Task>
     */
    public static function openTasksFor(FormSubmission $submission): Builder
    {
        return static::tasksFor($submission)
            ->whereIn('status', [TaskStatus::Todo->value, TaskStatus::InProgress->value, TaskStatus::Overdue->value]);
    }

    /**
     * @return Builder<Task>
     */
    private static function tasksFor(FormSubmission $submission): Builder
    {
        return Task::query()
            ->where('source_type', FormSubmission::class)
            ->where('source_id', $submission->id)
            ->whereNotNull('source_key');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rowsOf(FormSubmission $submission): array
    {
        $submission->loadMissing('values.formField', 'formTemplate');

        $rows = [];

        foreach ($submission->values as $value) {
            if ($value->formField?->field_type === FormFieldType::TaskTable && is_array($value->value)) {
                array_push($rows, ...array_values($value->value));
            }
        }

        return array_values(array_filter($rows, fn ($row) => is_array($row) && filled($row['row_id'] ?? null)));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function description(FormSubmission $submission, array $row): string
    {
        $lines = array_filter([
            filled($row['note'] ?? null) ? $row['note'] : null,
            "منبع: فرم «{$submission->formTemplate?->title}» به شمارهٔ {$submission->reference_code}",
        ]);

        return implode("\n", $lines);
    }
}
