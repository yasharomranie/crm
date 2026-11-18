<?php

namespace App\Domain\Forms;

use App\Enums\TaskPriority;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The rows of a «جدول وظیفه‌ساز» field: one row = one action item
 * (شرح، مسئول، مهلت، اولویت، توضیح). Every row carries a stable `row_id`, the
 * key that later ties it to its task. Stored as the field's value_json.
 */
class TaskTableRows
{
    /** Most rows one table may hold - a guard, not a real limit for a meeting. */
    public const MAX_ROWS = 200;

    /**
     * Cleans submitted rows: completely empty rows dropped, a row_id given to any row
     * without one, ids and priorities coerced.
     *
     * @param  array<int|string, mixed>|null  $rows
     * @return list<array{row_id: string, title: string, assigned_to: int|null, due_date: string|null, priority: string, note: string|null}>
     */
    public static function normalize(?array $rows): array
    {
        $clean = [];

        foreach (array_values($rows ?? []) as $row) {
            $title = trim((string) ($row['title'] ?? ''));

            // Only a completely empty row is dropped; a half-filled one is kept
            // so a saved draft loses nothing (a real submission can't reach
            // here without شرح and مسئول - the form requires both).
            if ($title === '' && blank($row['assigned_to'] ?? null) && blank($row['due_date'] ?? null) && blank($row['note'] ?? null)) {
                continue;
            }

            $clean[] = [
                'row_id' => filled($row['row_id'] ?? null) ? (string) $row['row_id'] : (string) Str::uuid(),
                'title' => $title,
                'assigned_to' => filled($row['assigned_to'] ?? null) ? (int) $row['assigned_to'] : null,
                'due_date' => filled($row['due_date'] ?? null) ? substr((string) $row['due_date'], 0, 10) : null,
                'priority' => static::priorityValue($row['priority'] ?? null),
                'note' => filled($row['note'] ?? null) ? trim((string) $row['note']) : null,
            ];
        }

        return $clean;
    }

    /**
     * A priority as its string value - the form's Select hands over the enum
     * itself, a draft or API hands over the string.
     */
    private static function priorityValue(mixed $priority): string
    {
        $value = $priority instanceof \BackedEnum ? $priority->value : (string) $priority;

        return TaskPriority::tryFrom($value)?->value ?? TaskPriority::Neither->value;
    }

    /**
     * The people a table's rows are assigned to, for showing names.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string> user id => name
     */
    public static function assigneeNames(array $rows): array
    {
        $ids = collect($rows)->pluck('assigned_to')->filter()->unique()->all();

        return $ids === [] ? [] : User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }
}
