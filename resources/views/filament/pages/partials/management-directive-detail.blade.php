<x-filament::section :heading="$directive->title">
    @php
        $me = auth()->id();
        $worker = (int)$directive->assigned_to === (int)$me;
        $issuer = (int)$directive->issued_by === (int)$me;
        $supervisor = (int)$directive->supervisor_id === (int)$me;
        $status = $directive->status->value;
        $active = ! $directive->status->isTerminal() && $status !== 'draft';
    @endphp
    <div style="display:grid;gap:1rem" dir="rtl">
        <p>{{ $directive->description }}</p>
        <p><strong>نتیجه مورد انتظار:</strong> {{ $directive->expected_result }}</p>
        <div style="display:flex;flex-wrap:wrap;gap:1rem"><span>مسئول: {{ $directive->assignee?->name ?? '—' }}</span><span>ناظر: {{ $directive->supervisor?->name ?? '—' }}</span><span>مهلت: {{ $directive->due_at?->toJalali() ?? '—' }}</span><span>پیشرفت: {{ $directive->progress }}٪</span><span>وضعیت: {{ $directive->status->label() }}</span></div>
        @if ($worker && $status === 'issued')
            <x-filament::button wire:click="perform('receive')">اعلام دریافت</x-filament::button>
        @endif
        @if ($worker && in_array($status,['received','returned','blocked'],true))
            <x-filament::button wire:click="perform('start')">شروع یا ادامه کار</x-filament::button>
        @endif
        @if (($worker || $issuer || $supervisor) && $active)
            <label for="management-note">گزارش یا دلیل اقدام</label>
            <textarea id="management-note" wire:model="note" rows="4" class="rounded-md dark:bg-gray-800"></textarea>
            @if ($worker && in_array($status,['in_progress','blocked','returned'],true))
                <label for="management-progress">درصد پیشرفت (۰ تا ۹۹)</label>
                <input id="management-progress" type="number" min="0" max="99" wire:model="progress" class="rounded-md dark:bg-gray-800">
                <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                    <x-filament::button wire:click="perform('report')">ثبت گزارش پیشرفت</x-filament::button>
                    <x-filament::button wire:click="perform('block')" color="warning">اعلام مانع</x-filament::button>
                    @if (in_array($status,['in_progress','returned'],true))
                        <x-filament::button wire:click="perform('submit')" color="success">ارسال گزارش برای بررسی</x-filament::button>
                    @endif
                </div>
            @endif
            @if ($issuer || ($worker && in_array($status,['issued','received','in_progress','blocked','returned'],true)))
                <label for="management-due">مهلت پیشنهادی جدید</label>
                <input id="management-due" type="datetime-local" wire:model="newDue" class="rounded-md dark:bg-gray-800">
                @if ($worker)<x-filament::button wire:click="perform('extend')" color="gray">درخواست تمدید</x-filament::button>@endif
                @if ($issuer)<x-filament::button wire:click="perform('change_due')" color="gray">ثبت تغییر مهلت</x-filament::button>@endif
            @endif
            @if ($status === 'awaiting_review' && ($issuer || $supervisor))
                <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                    <x-filament::button wire:click="perform('return')" color="warning">بازگشت برای اصلاح</x-filament::button>
                    @if ($issuer)
                        <x-filament::button wire:click="perform('close')" wire:confirm="دستور پس از تأیید مختومه می‌شود. مطمئن هستید؟" color="success">تأیید نهایی</x-filament::button>
                    @endif
                </div>
            @endif
        @endif
        <h3 style="font-weight:bold">تاریخچه و گزارش‌ها</h3>
        <ol style="display:grid;gap:.5rem">
            @foreach ($directive->events()->with('actor')->orderByDesc('id')->limit(100)->get() as $event)
                <li class="border-t border-gray-200 dark:border-gray-700" style="padding-block:.5rem"><strong>{{ ['issued'=>'صدور دستور','draft_created'=>'ایجاد پیش‌نویس','received'=>'دریافت','started'=>'شروع','progress_reported'=>'گزارش پیشرفت','blocker_reported'=>'مانع','submitted_for_review'=>'ارسال گزارش','returned_for_correction'=>'برگشت برای اصلاح','closed'=>'تأیید و مختومه','due_changed'=>'تغییر مهلت','extension_requested'=>'درخواست تمدید','commission_queued'=>'ارجاع به کمیسیون','commission_decision'=>'تصمیم کمیسیون'][$event->event_type] ?? 'اقدام ثبت‌شده' }}</strong> · {{ $event->actor?->name ?? 'سامانه' }} · {{ $event->occurred_at->toJalali() }}<br>{{ $event->note }}</li>
            @endforeach
        </ol>
    </div>
</x-filament::section>
