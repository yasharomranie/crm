@php
    $agendaRows = auth()->check() && \Illuminate\Support\Facades\Schema::hasTable('secretariat_agenda_entries')
        ? app(\App\Domain\ManagementSecretariat\CommissionAgenda::class)->visibleEntries(auth()->user(), $submission) : collect();
@endphp
@if ($agendaRows->isNotEmpty())
    <section dir="rtl" style="margin-block:1rem">
        <h2 class="section" style="font-size:1.1rem;font-weight:bold">دستورات ارجاع‌شده از مدیریت</h2>
        @if($submission->status===\App\Enums\FormSubmissionStatus::Approved && $agendaRows->where('state','finalized')->isNotEmpty())
            <p class="text-sm">ضمیمه رسمی دبیرخانه با کنترل دسترسی مستقل:
                <a href="{{ route('management-secretariat.commission-annex',['submission'=>$submission->id]) }}" target="_blank" rel="noopener">چاپ / PDF</a> ·
                <a href="{{ route('management-secretariat.commission-annex',['submission'=>$submission->id,'word'=>1]) }}">Word</a>
            </p>
        @endif
        <table @if($responsiveAgenda ?? false) class="sm-responsive-table" role="table" @endif style="width:100%;border-collapse:collapse;font-size:90%">
            <thead><tr>@foreach (['شماره دستور','مرجع','تاریخ صدور','شرح','اولویت','تصمیم','توضیح','مسئول پیشنهادی','مهلت پیشنهادی'] as $label)<th style="border:1px solid #ccc;padding:4px">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($agendaRows as $entry)
                <tr>
                    <td @if($responsiveAgenda ?? false) data-label="شماره دستور" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ $entry->snapshot['public_id'] ?? '—' }}</td>
                    <td @if($responsiveAgenda ?? false) data-label="مرجع" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ ($entry->snapshot['issuer_role'] ?? '') === 'chair' ? 'رئیس هیئت‌مدیره' : 'مدیر داخلی' }}</td>
                    <td @if($responsiveAgenda ?? false) data-label="تاریخ صدور" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ isset($entry->snapshot['issued_at']) ? \Illuminate\Support\Carbon::parse($entry->snapshot['issued_at'])->toJalali() : '—' }}</td>
                    <td @if($responsiveAgenda ?? false) data-label="شرح" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ $entry->snapshot['title'] ?? '—' }}<br>{{ $entry->snapshot['description'] ?? '' }}</td>
                    <td @if($responsiveAgenda ?? false) data-label="اولویت" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ ['normal'=>'عادی','important'=>'مهم','urgent'=>'فوری','critical'=>'بحرانی'][$entry->snapshot['priority'] ?? ''] ?? '—' }}</td>
                    <td @if($responsiveAgenda ?? false) data-label="تصمیم" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ ['approved_for_execution'=>'مصوب برای اجرا','deferred'=>'جلسه بعد','rejected'=>'رد با دلیل'][$entry->decision ?? ''] ?? 'بررسی نشده' }}</td>
                    <td @if($responsiveAgenda ?? false) data-label="توضیح" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ $entry->decision_note ?? '—' }}</td>
                    <td @if($responsiveAgenda ?? false) data-label="مسئول پیشنهادی" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ $entry->snapshot['proposed_assignee_name'] ?? '—' }}</td>
                    <td @if($responsiveAgenda ?? false) data-label="مهلت پیشنهادی" role="cell" @endif style="border:1px solid #ccc;padding:4px">{{ $entry->proposed_due_at?->toJalali() ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
@endif
