@php
    $me=(int)auth()->id();
    $status=$directive->status->value;
    $canReport=in_array($status,['in_progress','blocked','returned'],true);
    $canSubmit=in_array($status,['in_progress','returned'],true);
    $canExtend=in_array($status,['issued','received','in_progress','blocked','returned'],true);
    $isTerminal=$directive->status->isTerminal();
    $priority=['critical'=>'بحرانی','urgent'=>'فوری','important'=>'مهم','normal'=>'عادی'][$directive->priority]??'عادی';
    $items=$directive->items()->with('assignee')->orderBy('id')->get();
    $attachments=$directive->attachments()->latest('id')->limit(100)->get();
    $events=$directive->events()->with('actor')->orderByDesc('id')->limit(100)->get();
@endphp
<div class="secretariat-worker-form" dir="rtl" data-worker-directive-form>
    <style>
        .secretariat-worker-form{--sw-border:#64748b;--sw-panel-border:#d1d5db;--sw-surface:#fff;--sw-soft:#f8fafc;--sw-text:#172033;--sw-muted:#475569;--sw-accent:#a16207;--sw-danger:#b91c1c;--sw-error:#fef2f2;display:grid;gap:1rem;color:var(--sw-text);min-width:0}
        .dark .secretariat-worker-form{--sw-border:#64748b;--sw-panel-border:#475569;--sw-surface:#182235;--sw-soft:#101827;--sw-text:#f8fafc;--sw-muted:#cbd5e1;--sw-accent:#fbbf24;--sw-danger:#fca5a5;--sw-error:#451a1a}
        .secretariat-worker-form *{box-sizing:border-box}
        .secretariat-worker-form .sw-card{border:1px solid var(--sw-panel-border);border-radius:1rem;background:var(--sw-surface);padding:clamp(.85rem,2.4vw,1.4rem);display:grid;gap:.9rem;min-width:0}
        .secretariat-worker-form .sw-report{border:2px solid var(--sw-accent)}
        .secretariat-worker-form .sw-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:.6rem}
        .secretariat-worker-form .sw-kicker{font-size:.77rem;font-weight:700;color:var(--sw-accent)}
        .secretariat-worker-form .sw-title{font-size:clamp(1.15rem,2.5vw,1.5rem);font-weight:800;line-height:1.55;overflow-wrap:anywhere;margin:0}
        .secretariat-worker-form .sw-section-title{font-size:1.05rem;font-weight:800;line-height:1.65;margin:0}
        .secretariat-worker-form .sw-help{font-size:.83rem;color:var(--sw-muted);line-height:1.8}
        .secretariat-worker-form .sw-text{line-height:1.9;white-space:pre-wrap;overflow-wrap:anywhere}
        .secretariat-worker-form .sw-meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,165px),1fr));gap:.6rem}
        .secretariat-worker-form .sw-meta>div,.secretariat-worker-form .sw-result{border-radius:.7rem;background:var(--sw-soft);border:1px solid var(--sw-panel-border);padding:.75rem;min-width:0}
        .secretariat-worker-form .sw-meta strong{display:block;font-weight:700;margin-top:.2rem;overflow-wrap:anywhere}
        .secretariat-worker-form .sw-badge{display:inline-flex;align-items:center;gap:.25rem;padding:.3rem .6rem;border:1px solid var(--sw-border);border-radius:999px;font-weight:700;font-size:.8rem;background:var(--sw-soft)}
        .secretariat-worker-form .sw-badge--urgent{border-color:var(--sw-danger);color:var(--sw-danger)}
        .secretariat-worker-form .sw-field{display:grid;gap:.4rem;min-width:0}
        .secretariat-worker-form .sw-label{font-size:.95rem;font-weight:800;display:flex;align-items:center;flex-wrap:wrap;gap:.45rem}
        .secretariat-worker-form .sw-required{display:inline-block;color:var(--sw-danger);font-size:.71rem;font-weight:800;border:1px solid currentColor;border-radius:.35rem;padding:.12rem .38rem}
        .secretariat-worker-form .sw-input{display:block;width:100%;min-width:0;background:var(--sw-surface);color:var(--sw-text);border:2px solid var(--sw-border);border-radius:.65rem;padding:.8rem .85rem;font:inherit;line-height:1.7;min-height:48px;outline:none}
        .secretariat-worker-form textarea.sw-input{min-height:138px;resize:vertical}
        .secretariat-worker-form .sw-input::placeholder{color:var(--sw-muted);opacity:.85}
        .secretariat-worker-form .sw-input:focus{border-color:var(--sw-accent);outline:2px solid var(--sw-accent);outline-offset:2px}
        .secretariat-worker-form .sw-input[aria-invalid=true]{border:2px solid var(--sw-danger)}
        .secretariat-worker-form .sw-error{padding:.75rem .85rem;border:1px solid var(--sw-danger);background:var(--sw-error);color:var(--sw-danger);border-radius:.6rem;font-size:.87rem;font-weight:650;line-height:1.8}
        .secretariat-worker-form .sw-error-text{color:var(--sw-danger);font-size:.82rem;font-weight:700;line-height:1.7}
        .secretariat-worker-form .sw-buttons{display:flex;flex-wrap:wrap;align-items:center;gap:.6rem}
        .secretariat-worker-form .sw-buttons button{min-height:44px}
        .secretariat-worker-form .sw-progress{width:100%;height:.65rem;border-radius:20px;overflow:hidden;background:var(--sw-soft);border:1px solid var(--sw-panel-border)}
        .secretariat-worker-form .sw-progress>span{display:block;height:100%;background:#c0841a;border-radius:20px;max-width:100%}
        .secretariat-worker-form details.sw-card>summary{cursor:pointer;list-style-position:inside;font-weight:800;font-size:1rem;line-height:1.8;padding:.15rem 0;color:var(--sw-text)}
        .secretariat-worker-form details.sw-card[open]>summary{margin-bottom:.8rem}
        .secretariat-worker-form .sw-list{display:grid;gap:.65rem;padding:0;list-style:none;margin:0}
        .secretariat-worker-form .sw-list>li{border-top:1px solid var(--sw-panel-border);padding:.8rem 0;display:grid;gap:.5rem;min-width:0;overflow-wrap:anywhere}
        @media(max-width:640px){.secretariat-worker-form .sw-buttons>*{width:100%;justify-content:center}.secretariat-worker-form .sw-input{font-size:16px}.secretariat-worker-form .sw-card{border-radius:.8rem}.secretariat-worker-form .sw-meta{grid-template-columns:repeat(2,minmax(0,1fr))}}
    </style>
    @if($errors->any())
        <div class="sw-error" role="alert" aria-live="polite">
            <strong>لطفاً موارد مشخص‌شده را اصلاح کنید.</strong>
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif
    <section class="sw-card">
        <div class="sw-head">
            <div style="min-width:0">
                <div class="sw-kicker">دستور کاری شما</div>
                <h2 class="sw-title">{{ $directive->title }}</h2>
            </div>
            <div class="sw-buttons">
                <span class="sw-badge {{ in_array($directive->priority,['urgent','critical'],true)?'sw-badge--urgent':'' }}">اولویت: {{ $priority }}</span>
                <span class="sw-badge">{{ $directive->status->label() }}</span>
            </div>
        </div>
        <div class="sw-meta">
            <div><span class="sw-help">صادرکننده دستور</span><strong>{{ $directive->issuer?->name ?? '—' }}</strong></div>
            <div><span class="sw-help">مهلت تحویل</span><strong>{{ $directive->due_at?->toJalali() ?? 'بدون مهلت' }}</strong>@if($directive->isOverdue())<span class="sw-error-text">مهلت گذشته</span>@endif</div>
            <div><span class="sw-help">پیشرفت فعلی</span><strong>{{ \Illuminate\Support\Number::toPersian($directive->progress) }}٪</strong><div class="sw-progress" role="progressbar" aria-label="پیشرفت فعلی" aria-valuenow="{{ $directive->progress }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ max(0,min(100,$directive->progress)) }}%"></span></div></div>
        </div>
        <div>
            <h3 class="sw-section-title">شرح کار</h3>
            <div class="sw-text">{{ $directive->description }}</div>
        </div>
        <div class="sw-result"><h3 class="sw-section-title">نتیجه مورد انتظار و معیار تحویل</h3><div class="sw-text">{{ $directive->expected_result }}</div></div>
    </section>
    @if($status==='issued')
        <section class="sw-card sw-report"><h3 class="sw-section-title">گام اول: اعلام دریافت</h3><p class="sw-help">با اعلام دریافت، مدیر مطمئن می‌شود دستور را دیده‌اید. هنوز نیازی به نوشتن گزارش نیست.</p><div class="sw-buttons"><x-filament::button wire:click="perform('receive')" wire:loading.attr="disabled" wire:target="perform">اعلام دریافت</x-filament::button></div></section>
    @elseif($status==='received')
        <section class="sw-card sw-report"><h3 class="sw-section-title">گام بعد: شروع کار</h3><p class="sw-help">وقتی آماده انجام کار هستید، شروع را ثبت کنید. بعد از شروع، فرم گزارش باز می‌شود.</p><div class="sw-buttons"><x-filament::button wire:click="perform('start')" wire:loading.attr="disabled" wire:target="perform">شروع کار</x-filament::button></div></section>
    @elseif($status==='awaiting_review')
        <section class="sw-card"><h3 class="sw-section-title">گزارش شما ارسال شده است</h3><p class="sw-help">این دستور منتظر بررسی مدیر است. نتیجه در همین صفحه و سوابق نمایش داده می‌شود.</p></section>
    @elseif($isTerminal)
        <section class="sw-card"><h3 class="sw-section-title">{{ $directive->status->label() }}</h3><p class="sw-help">این دستور دیگر نیاز به اقدام اجرایی ندارد. سوابق آن محفوظ است.</p></section>
    @endif
    @if($canReport)
        <section class="sw-card sw-report" aria-labelledby="sw-report-title">
            <div class="sw-head"><div><div class="sw-kicker">گام انجام کار</div><h3 id="sw-report-title" class="sw-section-title">ثبت گزارش و تحویل کار</h3></div>@if(in_array($status,['blocked','returned'],true))<x-filament::button color="gray" wire:click="perform('start')" wire:loading.attr="disabled" wire:target="perform">شروع یا ادامه کار</x-filament::button>@endif</div>
            <p class="sw-help">اگر کار کامل شده، نتیجه را بنویسید و برای مدیر ارسال کنید. برای کار در حال انجام، گزارش پیشرفت ثبت کنید.</p>
            <div class="sw-field">
                <label for="management-note" class="sw-label">متن گزارش یا دلیل اقدام <span class="sw-required">الزامی</span></label>
                <textarea id="management-note" class="sw-input" wire:model="note" rows="5" maxlength="12000" required aria-required="true" aria-describedby="management-note-help management-note-error" aria-invalid="{{ $errors->has('note')?'true':'false' }}" placeholder="مثلاً: کار انجام شد، نتیجه در فایل پیوست ثبت شده است.">{{-- Bound by Livewire; no initial text --}}</textarea>
                <p id="management-note-help" class="sw-help">توضیح دهید چه کاری انجام داده‌اید، چه نتیجه‌ای به دست آمده یا چه مانعی وجود دارد.</p>
                <div id="management-note-error">@error('note')<p class="sw-error-text" role="alert">{{ $message }}</p>@enderror</div>
            </div>
            <div class="sw-field" style="max-width:340px">
                <label for="management-progress" class="sw-label">درصد پیشرفت <span class="sw-required">برای گزارش پیشرفت الزامی</span></label>
                <input id="management-progress" class="sw-input" type="number" dir="ltr" inputmode="numeric" min="0" max="99" step="1" wire:model="progress" aria-describedby="management-progress-help" aria-invalid="{{ $errors->has('progress')?'true':'false' }}">
                <p id="management-progress-help" class="sw-help">از صفر تا ۹۹؛ با تحویل نهایی، پیشرفت خودکار ۱۰۰٪ می‌شود.</p>
                @error('progress')<p class="sw-error-text" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="sw-buttons">
                @if($canSubmit)<x-filament::button color="success" wire:click="perform('submit')" wire:loading.attr="disabled" wire:target="perform" wire:confirm="گزارش نهایی برای بررسی مدیر ارسال شود؟">ارسال گزارش برای بررسی</x-filament::button>@endif
                <x-filament::button color="primary" wire:click="perform('report')" wire:loading.attr="disabled" wire:target="perform">ثبت گزارش پیشرفت</x-filament::button>
                <x-filament::button color="warning" outlined wire:click="perform('block')" wire:loading.attr="disabled" wire:target="perform">اعلام مانع</x-filament::button>
                <span class="sw-help" wire:loading wire:target="perform">در حال ثبت…</span>
            </div>
        </section>
    @endif
    @if($items->isNotEmpty())
        <section class="sw-card"><h3 class="sw-section-title">چک‌لیست و زیرکارها ({{ \Illuminate\Support\Number::toPersian($items->count()) }})</h3>
            <ul class="sw-list">
                @foreach($items as $item)
                    <li wire:key="worker-detail-item-{{ $item->id }}">
                        <strong>{{ $item->title }}</strong><span class="sw-help">{{ $item->kind==='subtask'?'زیرکار':'چک‌لیست' }} · {{ $item->assignee?->name ?? '—' }} · {{ $item->due_at?->toJalali() ?? 'بدون مهلت' }}</span>
                        @if($item->completed_at)<span class="sw-badge">تکمیل‌شده</span>@if($item->result_note)<p class="sw-text">{{ $item->result_note }}</p>@endif
                        @elseif(!$isTerminal && $status!=='awaiting_review' && ($item->kind==='checklist'||($item->kind==='subtask'&&(int)$item->assigned_to===$me)))
                            <div class="sw-field"><label class="sw-label" for="worker-item-note-{{ $item->id }}">نتیجه انجام @if($item->kind==='subtask')<span class="sw-required">الزامی</span>@else<span class="sw-help">اختیاری</span>@endif</label><input id="worker-item-note-{{ $item->id }}" class="sw-input" wire:model="subtaskNotes.{{ $item->id }}" maxlength="4000" placeholder="نتیجه این مورد را بنویسید" @if($item->kind==='subtask')required aria-required="true" @endif ></div>
                            <div class="sw-buttons"><x-filament::button size="sm" color="success" wire:click="completeWorkItem({{ $item->id }})" wire:loading.attr="disabled" wire:target="completeWorkItem">ثبت تکمیل</x-filament::button></div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if(!$directive->confidential)
        @php($existingTask=app(\App\Domain\ManagementSecretariat\DirectiveTaskLink::class)->visibleTask(auth()->user(),$directive))
        @if($existingTask)<section class="sw-card"><h3 class="sw-section-title">تسک اجرایی مرتبط</h3><p>{{ $existingTask->title }} · {{ $existingTask->status->getLabel() }}</p>@if(auth()->user()->can('update',$existingTask))<a class="text-primary-600 font-semibold" href="{{ \App\Filament\Resources\Tasks\TaskResource::getUrl('edit',['record'=>$existingTask]) }}">باز کردن تسک موجود</a>@endif</section>@endif
    @endif
    @if($attachments->isNotEmpty() || !$isTerminal)
        <details class="sw-card" @if($errors->has('evidence')||$errors->has('attachment'))open @endif >
            <summary>مستندات و پیوست‌ها ({{ \Illuminate\Support\Number::toPersian($attachments->count()) }})</summary>
            @if($attachments->isNotEmpty())<ul class="sw-list">@foreach($attachments as $attachment)<li><a class="text-primary-600 font-medium" href="{{ route('management-secretariat.attachments.show',['attachment'=>$attachment->id]) }}">{{ $attachment->original_name }}</a><span class="sw-help">{{ $attachment->created_at->toJalali() }}</span></li>@endforeach</ul>@endif
            @if(!$isTerminal)
                <div class="sw-field"><label class="sw-label" for="worker-evidence">افزودن مستند <span class="sw-help">اختیاری</span></label><input id="worker-evidence" class="sw-input" type="file" wire:model="evidence" accept=".pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.txt"><p class="sw-help">سند، تصویر یا PDF، حداکثر ۱۰ مگابایت.</p>@error('evidence')<p class="sw-error-text">{{ $message }}</p>@enderror @error('attachment')<p class="sw-error-text">{{ $message }}</p>@enderror</div>
                <div class="sw-buttons" style="margin-top:.7rem"><x-filament::button wire:click="uploadEvidence" wire:loading.attr="disabled" wire:target="evidence,uploadEvidence">ثبت مستند</x-filament::button><span class="sw-help" wire:loading wire:target="evidence,uploadEvidence">در حال بارگذاری…</span></div>
            @endif
        </details>
    @endif
    @if($canExtend)
        <details class="sw-card" @if($errors->has('extensionNote')||$errors->has('newDue')||$errors->has('dueAt'))open @endif >
            <summary>درخواست تمدید مهلت</summary>
            <p class="sw-help">این درخواست برای مدیر ثبت می‌شود؛ مهلت فعلی تا زمان تأیید مدیر تغییر نمی‌کند.</p>
            <div class="sw-field" style="margin-top:.8rem"><label for="management-due" class="sw-label">مهلت پیشنهادی جدید <span class="sw-required">الزامی</span></label>
                <input id="management-due" type="text" inputmode="text" class="sw-input" wire:model="newDue" placeholder="۱۴۰۵/۱۰/۰۷ ۱۲:۳۰" required aria-required="true" aria-invalid="{{ ($errors->has('newDue')||$errors->has('dueAt'))?'true':'false' }}">
                <p class="sw-help">تاریخ شمسی و ساعت تهران.</p>@error('newDue')<p class="sw-error-text" role="alert">{{ $message }}</p>@enderror @error('dueAt')<p class="sw-error-text" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="sw-field" style="margin-top:.8rem"><label for="worker-extension-note" class="sw-label">دلیل تمدید <span class="sw-required">الزامی</span></label><textarea id="worker-extension-note" class="sw-input" rows="3" maxlength="4000" wire:model="extensionNote" required aria-required="true" aria-invalid="{{ $errors->has('extensionNote')?'true':'false' }}" placeholder="چرا زمان بیشتری لازم دارید؟"></textarea>@error('extensionNote')<p class="sw-error-text" role="alert">{{ $message }}</p>@enderror</div>
            <div class="sw-buttons" style="margin-top:.75rem"><x-filament::button wire:click="requestEmployeeExtension" wire:loading.attr="disabled" wire:target="requestEmployeeExtension">ثبت درخواست تمدید</x-filament::button></div>
        </details>
    @endif
    <details class="sw-card">
        <summary>سوابق و گزارش‌های قبلی ({{ \Illuminate\Support\Number::toPersian($events->count()) }})</summary>
        <ol class="sw-list">
            @foreach($events as $event)
                <li><strong>{{ ['issued'=>'صدور دستور','draft_created'=>'ایجاد پیش‌نویس','received'=>'اعلام دریافت','started'=>'شروع کار','progress_reported'=>'ثبت پیشرفت','blocker_reported'=>'اعلام مانع','submitted_for_review'=>'ارسال گزارش','returned_for_correction'=>'برگشت برای اصلاح','closed'=>'تأیید نهایی','due_changed'=>'تغییر مهلت','extension_requested'=>'درخواست تمدید','extension_rejected'=>'رد درخواست تمدید','commission_queued'=>'ارجاع به کمیسیون','commission_decision'=>'تصمیم کمیسیون','work_item_completed'=>'تکمیل زیرکار','reassigned'=>'تغییر مسئول','cancelled'=>'لغو دستور','reopened'=>'بازگشایی'][$event->event_type]??'اقدام ثبت‌شده' }}</strong><span class="sw-help">{{ $event->actor?->name ?? 'سامانه' }} · {{ $event->occurred_at->toJalali() }}</span>@if($event->note)<p class="sw-text">{{ $event->note }}</p>@endif</li>
            @endforeach
        </ol>
    </details>
</div>
