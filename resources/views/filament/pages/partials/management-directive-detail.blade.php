<x-filament::section :heading="$directive->title">
    @php
        $me = auth()->id();
        $worker = (int)$directive->assigned_to === (int)$me;
        $issuer = (int)$directive->issued_by === (int)$me;
        $supervisor = (int)$directive->supervisor_id === (int)$me;
        $status = $directive->status->value;
        $active = ! $directive->status->isTerminal() && $status !== 'draft';
    @endphp
    <div style="display:grid;gap:1rem" dir="rtl" data-manager-directive-form>
        @if($errors->any())
            <div role="alert" aria-live="polite" class="sm-summary">
                @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif
        <div class="sm-card">
            <h3 class="sm-section-title">شناسنامه دستور و وضعیت اجرا</h3>
            <div class="sm-meta">
                <div><span class="sm-help">صادرکننده</span><strong>{{ $directive->issuer?->name ?? '—' }}</strong></div>
                <div><span class="sm-help">مسئول اجرا</span><strong>{{ $directive->assignee?->name ?? '—' }}</strong></div>
                <div><span class="sm-help">ناظر</span><strong>{{ $directive->supervisor?->name ?? '—' }}</strong></div>
                <div><span class="sm-help">مهلت تحویل</span><strong>{{ $directive->due_at?->toJalali() ?? '—' }}</strong>@if($directive->isOverdue())<span style="color:var(--sm-danger)">معوق</span>@endif</div>
                <div><span class="sm-help">اولویت</span><strong>{{ ['critical'=>'بحرانی','urgent'=>'فوری','important'=>'مهم','normal'=>'عادی'][$directive->priority]??'عادی' }}</strong></div>
                <div><span class="sm-help">وضعیت / پیشرفت</span><strong>{{ $directive->status->label() }} · {{ \Illuminate\Support\Number::toPersian($directive->progress) }}٪</strong></div>
            </div>
            <div class="sm-field"><h3 class="sm-section-title">شرح کار</h3><div class="sm-copy">{{ $directive->description }}</div></div>
            <div class="sm-result"><strong>نتیجه مورد انتظار و معیار تحویل</strong><p class="sm-copy">{{ $directive->expected_result }}</p></div>
        </div>
        @if($status==='awaiting_review')
            @php($submission=$directive->events()->where('event_type','submitted_for_review')->with('actor')->latest('id')->first())
            <div class="sm-card sm-action-card"><h3 class="sm-section-title">آخرین گزارش تحویل کار برای بررسی مدیر</h3>
                @if($submission)<span class="sm-help">{{ $submission->actor?->name ?? '—' }} · {{ $submission->occurred_at?->toJalali() ?? '—' }}</span><p class="sm-copy">{{ $submission->note }}</p>@else<p class="sm-help">متن گزارش نهایی در سوابق موجود نیست.</p>@endif
            </div>
        @endif
        @if ($worker && $status === 'issued')
            <x-filament::button wire:click="perform('receive')">اعلام دریافت</x-filament::button>
        @endif
        @if ($worker && in_array($status,['received','returned','blocked'],true))
            <x-filament::button wire:click="perform('start')">شروع یا ادامه کار</x-filament::button>
        @endif
        @if ($issuer && $status === 'draft')
            <div class="sm-card sm-action-card"><h3 class="sm-section-title">تکمیل و صدور پیش‌نویس</h3>
            <label>مسئول <span class="sm-required">الزامی</span> <select wire:model="targetUser" class="rounded-md dark:bg-gray-800"><option value="">انتخاب مسئول</option>@foreach ($this->participantChoices() as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
            <label>مهلت <span class="sm-required">الزامی</span> <input type="text" inputmode="text" placeholder="۱۴۰۵/۱۰/۰۷ ۱۲:۳۰" wire:model="newDue" class="rounded-md dark:bg-gray-800"></label>
            <div class="sm-actions"><x-filament::button wire:click="perform('issue_draft')" wire:confirm="این پیش‌نویس به دستور اجرایی تبدیل می‌شود.">صدور پیش‌نویس</x-filament::button></div></div>
        @endif
        @if (($worker || $issuer || $supervisor) && $active)
            <div class="sm-card sm-action-card">
            <h3 class="sm-section-title">{{ $status==='awaiting_review' ? 'بررسی و تصمیم مدیر' : 'ثبت گزارش یا اقدام مدیریتی' }}</h3>
            <div class="sm-field"><label for="management-note">متن گزارش، نظر مدیر یا دلیل اقدام <span class="sm-required">برای این اقدامات الزامی</span></label>
            <textarea id="management-note" wire:model="note" rows="5" maxlength="12000" required aria-required="true" aria-describedby="manager-note-help" aria-invalid="{{ $errors->has('note')?'true':'false' }}" placeholder="نظر یا نتیجه بررسی را روشن و مستند بنویسید."></textarea>
            <p id="manager-note-help" class="sm-help">برای تأیید، بازگشت، تغییر مسئول، تمدید، لغو یا ثبت گزارش، دلیل و نتیجه را وارد کنید.</p>
            @error('note')<p style="color:var(--sm-danger);font-weight:700" role="alert">{{ $message }}</p>@enderror
            </div>
            @if ($status === 'awaiting_review' && ($issuer || $supervisor))
                <div class="sm-actions">
                    @if ($issuer)<x-filament::button wire:click="perform('close')" wire:confirm="دستور پس از تأیید مختومه می‌شود. مطمئن هستید؟" color="success" wire:loading.attr="disabled" wire:target="perform">تأیید نهایی و مختومه کردن</x-filament::button>@endif
                    <x-filament::button wire:click="perform('return')" color="warning" wire:loading.attr="disabled" wire:target="perform">بازگشت برای اصلاح</x-filament::button>
                </div>
            @endif
            @if ($worker && in_array($status,['in_progress','blocked','returned'],true))
                <label for="management-progress">درصد پیشرفت (۰ تا ۹۹) <span class="sm-required">برای گزارش پیشرفت</span></label>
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
                <label for="management-due">مهلت پیشنهادی جدید (شمسی، ساعت تهران) <span class="sm-required">برای تغییر مهلت</span></label>
                <input id="management-due" type="text" inputmode="text" placeholder="۱۴۰۵/۱۰/۰۷ ۱۲:۳۰" wire:model="newDue" class="rounded-md dark:bg-gray-800">
                @if ($worker)<x-filament::button wire:click="perform('extend')" color="gray">درخواست تمدید</x-filament::button>@endif
                @if ($issuer)<x-filament::button wire:click="perform('change_due')" color="gray">ثبت تغییر مهلت</x-filament::button>@endif
            @endif
            </div>
        @endif
        @if (($issuer || $supervisor) && $active && in_array($status,['issued','received','in_progress','blocked','returned'],true))
            <div class="sm-card"><h3 class="sm-section-title">تغییر مسئول اجرا</h3><p class="sm-help">دلیل تغییر را در کادر نظر مدیر بنویسید.</p>
            <label>مسئول جدید <span class="sm-required">الزامی</span> <select wire:model="targetUser" class="rounded-md dark:bg-gray-800"><option value="">مسئول جدید</option>@foreach ($this->participantChoices() as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
            <x-filament::button wire:click="perform('reassign')" wire:confirm="مسئول دستور تغییر کرده و دریافت جدید لازم خواهد بود." color="gray">ثبت تغییر مسئول با دلیل بالا</x-filament::button></div>
        @endif
        @if ($issuer && $active)
            <div class="sm-card"><h3 class="sm-section-title">لغو دستور</h3><p class="sm-help">فقط در صورت لزوم، پس از نوشتن دلیل لغو در کادر نظر مدیر، دستور را لغو کنید.</p><div class="sm-actions"><x-filament::button wire:click="perform('cancel')" wire:confirm="دستور لغو می‌شود و سابقه محفوظ می‌ماند." color="danger">لغو دستور با دلیل بالا</x-filament::button></div></div>
        @endif
        @if ($issuer && $directive->status->isTerminal())
            <div class="sm-card sm-action-card"><h3 class="sm-section-title">بازگشایی دستور</h3><label>دلیل بازگشایی <span class="sm-required">الزامی</span> <textarea rows="2" wire:model="note" class="rounded-md dark:bg-gray-800"></textarea></label>
            <label>مهلت تازه <span class="sm-required">الزامی</span> <input type="text" inputmode="text" placeholder="۱۴۰۵/۱۰/۰۷ ۱۲:۳۰" wire:model="newDue" class="rounded-md dark:bg-gray-800"></label>
            <x-filament::button wire:click="perform('reopen')" wire:confirm="دستور با حفظ سابقه دوباره فعال می‌شود.">بازگشایی کنترل‌شده</x-filament::button></div>
        @endif
                @if(!$directive->confidential)
            @php($existingTask=app(\App\Domain\ManagementSecretariat\DirectiveTaskLink::class)->visibleTask(auth()->user(),$directive))
            @if($existingTask)
                <p>تسک اجرایی مرتبط: {{ $existingTask->title }} · {{ $existingTask->status->getLabel() }} @if(auth()->user()->can('update',$existingTask))<a class="text-primary-600" href="{{ \App\Filament\Resources\Tasks\TaskResource::getUrl('edit',['record'=>$existingTask]) }}">باز کردن تسک موجود</a>@endif</p>
            @elseif($directive->task_id)<p class="text-sm text-gray-500">ارتباط تسک نیازمند بازبینی دسترسی یا مسئول است.</p>@endif
            @if(($issuer || $supervisor) && $active && ($directive->task_id || count($this->taskChoices())))
                <label>اتصال به تسک اجرایی موجود <select wire:model="linkedTask" class="rounded-md dark:bg-gray-800"><option value="">انتخاب تسک مجاز</option>@foreach($this->taskChoices() as $id=>$title)<option value="{{ $id }}">{{ $title }}</option>@endforeach</select></label>
                <x-filament::button wire:click="linkTask" color="gray" wire:confirm="فقط ارتباط ثبت می‌شود؛ هیچ محتوای دستور در تسک کپی نمی‌شود.">ثبت ارتباط با دلیل بالا</x-filament::button>
                @if($directive->task_id)<x-filament::button wire:click="linkTask(true)" color="gray" wire:confirm="ارتباط حذف می‌شود، اما تسک و دستور حفظ می‌شوند.">لغو ارتباط با دلیل بالا</x-filament::button>@endif
            @endif
        @endif
        <div class="sm-card"><h3 class="sm-section-title">چک‌لیست و زیرکارها</h3>
        <ul style="display:grid;gap:.5rem">
            @foreach ($directive->items()->with('assignee')->orderBy('id')->get() as $item)
                <li wire:key="work-item-{{ $item->id }}" class="border-t border-gray-200 dark:border-gray-700" style="padding-block:.5rem">
                    <strong>{{ $item->title }}</strong> · {{ $item->kind === 'subtask' ? 'زیرکار' : 'چک‌لیست' }} · {{ $item->assignee?->name ?? '—' }} · {{ $item->due_at?->toJalali() ?? '—' }}
                    @if ($item->completed_at)<span>تکمیل‌شده: {{ $item->result_note }}</span>
                    @elseif (($item->kind === 'checklist' && $worker) || ($item->kind === 'subtask' && (int)$item->assigned_to === (int)$me))
                        <x-filament::button size="xs" wire:click="completeWorkItem({{ $item->id }})" color="success">تکمیل با گزارش بالا</x-filament::button>
                    @endif
                </li>
            @endforeach
        </ul>
        @if (($issuer || $supervisor) && ! $directive->status->isTerminal() && $status !== 'awaiting_review')
            <div style="display:grid;gap:.5rem">
                <label>عنوان <span class="sm-required">الزامی</span> <input wire:model="itemTitle" class="rounded-md dark:bg-gray-800"></label>
                <label>نوع <select wire:model="itemKind" class="rounded-md dark:bg-gray-800"><option value="checklist">چک‌لیست</option><option value="subtask">زیرکار</option></select></label>
                <label>مسئول زیرکار <span class="sm-required">برای زیرکار</span> <select wire:model="itemAssignee" class="rounded-md dark:bg-gray-800"><option value="">انتخاب مسئول</option>@foreach ($this->participantChoices() as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>مهلت زیرکار <span class="sm-required">برای زیرکار</span> <input type="text" inputmode="text" placeholder="۱۴۰۵/۱۰/۰۷ ۱۲:۳۰" wire:model="itemDue" class="rounded-md dark:bg-gray-800"></label>
                <x-filament::button wire:click="addWorkItem" color="gray">افزودن آیتم</x-filament::button>
            </div>
        @endif
        </div><details class="sm-card"><summary>مستندات خصوصی دستور</summary>
        <ul>
        @foreach ($directive->attachments()->latest('id')->limit(100)->get() as $attachment)
            <li><a class="text-primary-600" href="{{ route('management-secretariat.attachments.show',['attachment'=>$attachment->id]) }}">{{ $attachment->original_name }}</a> · {{ $attachment->created_at->toJalali() }}</li>
        @endforeach
        </ul>
        @if (($worker || $issuer || $supervisor) && ! $directive->status->isTerminal())
            <label>بارگذاری مستند (PDF، عکس یا سند، حداکثر ۱۰ مگابایت) <input type="file" wire:model="evidence"></label>
            @error('evidence')<p class="text-danger-600">{{ $message }}</p>@enderror
            <x-filament::button wire:click="uploadEvidence" wire:loading.attr="disabled" color="gray">ثبت مستند</x-filament::button>
        @endif
        </details><details class="sm-card"><summary>تاریخچه و گزارش‌ها</summary>
        <ol style="display:grid;gap:.5rem">
            @foreach ($directive->events()->with('actor')->orderByDesc('id')->limit(100)->get() as $event)
                <li class="border-t border-gray-200 dark:border-gray-700" style="padding-block:.5rem"><strong>{{ ['issued'=>'صدور دستور','draft_created'=>'ایجاد پیش‌نویس','received'=>'دریافت','started'=>'شروع','progress_reported'=>'گزارش پیشرفت','blocker_reported'=>'مانع','submitted_for_review'=>'ارسال گزارش','returned_for_correction'=>'برگشت برای اصلاح','closed'=>'تأیید و مختومه','due_changed'=>'تغییر مهلت','extension_requested'=>'درخواست تمدید','extension_rejected'=>'رد درخواست تمدید','commission_queued'=>'ارجاع به کمیسیون','commission_decision'=>'تصمیم کمیسیون'][$event->event_type] ?? 'اقدام ثبت‌شده' }}</strong> · {{ $event->actor?->name ?? 'سامانه' }} · {{ $event->occurred_at->toJalali() }}<br>{{ $event->note }}</li>
            @endforeach
        </ol></details>
    </div>
</x-filament::section>
