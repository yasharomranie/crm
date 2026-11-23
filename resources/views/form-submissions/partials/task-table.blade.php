{{--
    A «جدول وظیفه‌ساز» answer: the action items typed into the form, with the
    person each one is assigned to. The live detail page can also pass
    $completableTasks (task IDs by row ID). Exports use plain markup.

    Expects $rows: list of rows (title, assigned_to, due_date, priority, note, row_id)
    and optionally $submission, whose tasks' live status is shown per row.
--}}
@php
    $names = \App\Domain\Forms\TaskTableRows::assigneeNames($rows);
    $statuses = isset($submission) ? \App\Domain\Forms\FormTaskGenerator::statusesFor($submission) : [];
    $toPersian = fn ($text) => \Illuminate\Support\Number::toPersian((string) $text);
@endphp
<table style="width:100%;border-collapse:collapse;font-size:90%;">
    <thead>
        <tr>
            <th style="border:1px solid #ccc;padding:4px 6px;background:#f4f4f3;">#</th>
            <th style="border:1px solid #ccc;padding:4px 6px;background:#f4f4f3;">شرح</th>
            <th style="border:1px solid #ccc;padding:4px 6px;background:#f4f4f3;">مسئول</th>
            <th style="border:1px solid #ccc;padding:4px 6px;background:#f4f4f3;">مهلت</th>
            <th style="border:1px solid #ccc;padding:4px 6px;background:#f4f4f3;">وضعیت</th>
            <th style="border:1px solid #ccc;padding:4px 6px;background:#f4f4f3;">توضیح</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $index => $row)
            <tr>
                <td style="border:1px solid #ccc;padding:4px 6px;">{{ $toPersian($index + 1) }}</td>
                <td style="border:1px solid #ccc;padding:4px 6px;">{{ $row['title'] ?? '' }}</td>
                <td style="border:1px solid #ccc;padding:4px 6px;">{{ $names[$row['assigned_to'] ?? 0] ?? '—' }}</td>
                <td style="border:1px solid #ccc;padding:4px 6px;">{{ filled($row['due_date'] ?? null) ? \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($row['due_date']))->format('Y/m/d') : '—' }}</td>
                <td style="border:1px solid #ccc;padding:4px 6px;">
                    {{ ($statuses[$row['row_id'] ?? ''] ?? null)?->getLabel() ?? '—' }}
                    @if ($taskId = $completableTasks[$row['row_id'] ?? ''] ?? null)
                        <x-filament::button
                            type="button"
                            size="xs"
                            wire:click="completeFormTask({{ $taskId }})"
                            wire:loading.attr="disabled"
                            wire:target="completeFormTask"
                        >
                            تکمیل وظیفه
                        </x-filament::button>
                    @endif
                </td>
                <td style="border:1px solid #ccc;padding:4px 6px;">{{ $row['note'] ?? '' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
