<div dir="rtl" class="secretariat-responsive-section" style="border:1px solid #d6d3d1;border-radius:12px;padding:1rem;min-width:0">
    @include('filament.pages.partials.secretariat-mobile-styles')
    <h3 style="font-weight:700;font-size:1.1rem">دستورات ارجاع‌شده از مدیریت</h3>
    <p class="text-sm text-gray-500">دستورهای در صف جلسه با ذخیره پیش‌نویس به همین فرم متصل می‌شوند؛ تصمیم‌های ثبت‌نشده پس از تأیید جلسه برای جلسه بعد در صف می‌مانند.</p>
    <div class="sm-table-wrap"><table role="table" class="sm-responsive-table" style="width:100%;text-align:right;margin-top:.75rem">
        <thead><tr role="row"><th role="columnheader" scope="col">عنوان دستور</th><th role="columnheader" scope="col">مرجع صدور</th><th role="columnheader" scope="col">اولویت</th><th role="columnheader" scope="col">وضعیت و تصمیم</th></tr></thead>
        <tbody>
        @foreach ($this->agendaRows() as $agenda)
            <tr role="row" wire:key="agenda-{{ $agenda->id }}" class="border-t border-gray-200 dark:border-gray-700">
                <td role="cell" data-label="عنوان دستور" style="padding:.5rem">{{ $agenda->snapshot['title'] ?? $agenda->directive->title }}<br><span class="text-xs">{{ $agenda->directive->public_id }}</span></td>
                <td role="cell" data-label="مرجع صدور">{{ ($agenda->snapshot['issuer_role'] ?? $agenda->directive->issuer_role->value) === 'chair' ? 'رئیس هیئت‌مدیره' : 'مدیر داخلی' }}</td>
                <td role="cell" data-label="اولویت">{{ $agenda->snapshot['priority'] ?? $agenda->directive->priority }}</td>
                <td role="cell" data-label="وضعیت و تصمیم" class="sm-card-full" style="padding:.5rem">
                    @if ($agenda->state === 'queued')
                        <span class="text-sm">در صف — ابتدا پیش‌نویس جلسه را ذخیره کنید.</span>
                    @else
                        @if ($agenda->decision)<p class="text-sm">تصمیم ثبت‌شده: {{ ['approved_for_execution'=>'مصوب برای اجرا','deferred'=>'جلسه بعد','rejected'=>'رد با دلیل'][$agenda->decision] ?? '—' }} — {{ $agenda->decision_note }}</p>@endif
                        <label class="text-xs" for="decision-{{ $agenda->id }}">تصمیم</label>
                        <select id="decision-{{ $agenda->id }}" wire:model="agendaDecisions.{{ $agenda->id }}.decision" class="rounded-md dark:bg-gray-800">
                            <option value="">انتخاب تصمیم</option><option value="approved_for_execution">مصوب برای اجرا</option><option value="deferred">انتقال به جلسه بعد</option><option value="rejected">رد با دلیل</option>
                        </select>
                        <label class="text-xs" for="agenda-assignee-{{ $agenda->id }}">مسئول پیشنهادی</label>
                        <select id="agenda-assignee-{{ $agenda->id }}" wire:model="agendaDecisions.{{ $agenda->id }}.proposed_assignee" class="rounded-md dark:bg-gray-800">
                            <option value="">انتخاب مسئول</option>@foreach ($this->agendaAssignees($agenda->id) as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </select>
                        <label class="text-xs" for="agenda-due-{{ $agenda->id }}">مهلت پیشنهادی</label>
                        <input id="agenda-due-{{ $agenda->id }}" type="text" inputmode="numeric" placeholder="۱۴۰۵/۱۰/۰۷ ۱۲:۳۰" wire:model="agendaDecisions.{{ $agenda->id }}.proposed_due_at" class="rounded-md dark:bg-gray-800">
                        <label class="text-xs" for="agenda-note-{{ $agenda->id }}">شرح تصمیم</label>
                        <textarea id="agenda-note-{{ $agenda->id }}" wire:model="agendaDecisions.{{ $agenda->id }}.decision_note" class="rounded-md dark:bg-gray-800 w-full"></textarea>
                        <button type="button" wire:click="saveAgendaDecision({{ $agenda->id }})" class="text-primary-600 font-medium">ثبت تصمیم</button>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div>
