@if($workStale)
<p role="alert" class="sa-warning">پیش‌نویس عملیات کارتابل در تب دیگری تغییر کرده است؛ صفحه را تازه‌سازی کنید.</p>
@elseif($workStage)
<section class="sa-directive-draft" aria-label="پیش‌نویس عملیات کارتابل" wire:key="work-{{ $workDraft['revision'] }}">
    <div class="sa-draft-head"><strong>{{ \App\Domain\ManagementSecretariat\SecretariatWorkAgent::KINDS[$workDraft['kind']] }}</strong><span>هنوز ثبت نشده</span></div>
    @if($workStage==='target')
        <div class="sa-draft-options">
        @foreach($workCandidates as $candidate)
        <button type="button" wire:key="work-candidate-{{ $candidate->public_id }}" wire:click="chooseWorkDirective('{{ $candidate->public_id }}')" wire:loading.attr="disabled">{{ $candidate->title }} · {{ $candidate->status->label() }}<br><bdi dir="ltr">{{ $candidate->public_id }}</bdi></button>
        @endforeach
        </div>
    @else
        @if($workRecord)<p class="sa-muted">دستور: {{ $workRecord->title }} · وضعیت فعلی: {{ $workRecord->status->label() }}</p>
        @else<p class="sa-warning">دستور دیگر قابل مشاهده یا قابل اقدام نیست.</p>@endif
        @if($workRecord && !$workRecordStale && isset($workDraft['extension_request']))
            @php($request=app(\App\Domain\ManagementSecretariat\DirectiveWorkflow::class)->pendingExtension($workRecord))
            @if($request && (int)$request->id===$workDraft['extension_request']['id'])
                <div class="sa-evidence">
                    <strong>درخواست واقعی مسئول اجرا</strong>
                    <p>مهلت فعلی: {{ $workRecord->due_at ? \Morilog\Jalali\Jalalian::fromCarbon($workRecord->due_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') : 'تعیین نشده' }}</p>
                    <p>مهلت درخواستی: {{ $workDraft['extension_request']['requested_display'] }}</p>
                    <p>{{ $request->note }}</p>
                </div>
            @endif
        @endif
        @if($workRecordStale)<p role="alert" class="sa-warning">دستور پس از تهیه پیش‌نویس تغییر کرده است؛ پیش‌نویس را لغو کنید و دوباره وضعیت فعلی را بررسی کنید.</p>@endif
        @if($workStage==='new_assignee'&&!$workRecordStale)
            <div class="sa-draft-options">
            @foreach(array_slice($workAssignees,0,30,true) as $id=>$name)
                <button type="button" wire:key="work-assignee-{{ $id }}" wire:click="chooseWorkAssignee({{ $id }})" wire:loading.attr="disabled">{{ $name }} · #{{ $id }}</button>
            @endforeach
            </div>
            @if(count($workAssignees)>30)<p class="sa-muted">نام دقیق مسئول مورد نظر را بنویسید.</p>@endif
        @endif
        @if(isset($workDraft['values']['new_assignee'])&&!$workRecordStale)
            <p class="sa-muted">مسئول قبلی: {{ $workRecord?->assignee?->name ?? 'بدون مسئول' }}<br>مسئول جدید: {{ $workAssignees[$workDraft['values']['new_assignee']] ?? 'دیگر قابل انتخاب نیست' }}</p>
            @if($workStage==='ready')<button class="sa-draft-edit" type="button" wire:click="editWorkField('new_assignee')" wire:loading.attr="disabled">اصلاح مسئول جدید</button>@endif
        @endif
        @if($workDraft['kind']==='submit'&&$workRecord&&!$workRecordStale&&in_array($workStage,['note','ready'],true))
            <div class="sa-evidence">
                <strong>مدارک خصوصی ثبت‌شده: {{ $workEvidenceCount }}</strong>
                <label for="sa-work-evidence">افزودن مدرک تحویل (اختیاری)</label>
                <input id="sa-work-evidence" wire:model="workEvidence" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.txt">
                <small class="sa-muted">حداکثر ۱۰ مگابایت. ثبت مدرک جدا از ارسال نتیجه است.</small>
                @if($workEvidence)
                    <button class="sa-history" type="button" wire:click="attachWorkEvidence" wire:loading.attr="disabled" wire:target="attachWorkEvidence,workEvidence">تأیید و ثبت مدرک خصوصی</button>
                @endif
                <p style="display:none" wire:loading wire:target="workEvidence,attachWorkEvidence" role="status">در حال آماده‌سازی مدرک…</p>
                @error('workEvidence')<p class="sa-warning" role="alert">{{ $message }}</p>@enderror
            </div>
        @endif
        <dl class="sa-draft-rows">
        @foreach($workRows as $row)
            <div class="sa-draft-row"><dt>{{ $row['label'] }}</dt><dd>@if($row['field']==='due_at')<bdi dir="ltr">{{ $row['value'] }}</bdi>@else{{ $row['value'] }}@endif</dd>
                @if($workStage==='ready' && !$workRecordStale)<button type="button" class="sa-draft-edit" aria-label="اصلاح {{ $row['label'] }}" wire:click="editWorkField('{{ $row['field'] }}')" wire:loading.attr="disabled">اصلاح</button>@endif
            </div>
        @endforeach
        </dl>
    @endif
    @if($workStage==='ready'&&!$workRecordStale&&($workDraft['kind']!=='reassign'||isset($workAssignees[$workDraft['values']['new_assignee']??0])))
        <p class="sa-muted">{{ match($workDraft['kind']) {
            'extension'=>'فقط درخواست تمدید ثبت می‌شود؛ مهلت فعلی تا تصمیم صادرکننده تغییر نمی‌کند.',
            'receive'=>'دریافت دستور ثبت می‌شود؛ هنوز اجرای کار شروع نمی‌شود.',
            'start'=>'وضعیت دستور به در حال انجام تغییر می‌کند.',
            'submit'=>'نتیجه برای بررسی مقام مجاز ثبت می‌شود؛ دستور خودکار بسته نمی‌شود. چک‌لیست و زیرکارهای باز باید کامل باشند.',
            'approve'=>'با تأیید مقام صادرکننده، دستور به‌صورت نهایی بسته می‌شود.',
            'return'=>'گزارش برای اصلاح به مسئول اجرا برمی‌گردد؛ دستور بسته نمی‌شود.',
            'extension_approve'=>'فقط همان مهلت درخواستی پس از تأیید صادرکننده اعمال می‌شود.',
            'extension_reject'=>'تصمیم رد ثبت می‌شود و مهلت قبلی تغییر نمی‌کند.',
            'reassign'=>'مسئول تغییر می‌کند و دستور برای دریافت مسئول جدید ارسال می‌شود. مهلت تغییر نمی‌کند.',
            default=>'گزارش و درصد پیشرفت در تاریخچه واقعی دستور ثبت می‌شود.',
        } }} از همین گفتگو پیام خارجی مستقیم ارسال نمی‌شود؛ یادآوری‌های زمان‌بندی‌شده ممکن است طبق تنظیمات سازمان ارسال شوند.</p>
        <div class="sa-draft-actions"><button type="button" class="sa-draft-confirm" wire:click="confirmWork" wire:loading.attr="disabled">تأیید و ثبت عملیات کارتابل</button><button type="button" wire:click="cancelWork" wire:loading.attr="disabled">لغو پیش‌نویس</button></div>
    @else
        <div class="sa-draft-actions"><button type="button" wire:click="cancelWork" wire:loading.attr="disabled">لغو پیش‌نویس</button></div>
    @endif
</section>
@endif
@if($workReceiptRecord)
<section class="sa-directive-draft sa-draft-result" role="status">
    <strong>نتیجه ثبت‌شده · {{ \App\Domain\ManagementSecretariat\SecretariatWorkAgent::KINDS[$workReceipt['kind']] }}</strong><p>{{ $workReceiptRecord->title }}</p>
    <p class="sa-muted">وضعیت فعلی: {{ $workReceiptRecord->status->label() }} · پیشرفت {{ $workReceiptRecord->progress??0 }}٪</p>
    <div class="sa-draft-actions"><a href="{{ \App\Filament\Pages\ManagementSecretariatDashboard::getUrl(['directive'=>$workReceiptRecord->public_id]) }}">مشاهده دستور و تاریخچه</a></div>
</section>
@endif
