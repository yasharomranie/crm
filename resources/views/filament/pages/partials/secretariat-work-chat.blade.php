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
        @if($workRecordStale)<p role="alert" class="sa-warning">دستور پس از تهیه پیش‌نویس تغییر کرده است؛ پیش‌نویس را لغو کنید و دوباره وضعیت فعلی را بررسی کنید.</p>@endif
        <dl class="sa-draft-rows">
        @foreach($workRows as $row)
            <div class="sa-draft-row"><dt>{{ $row['label'] }}</dt><dd>@if($row['field']==='due_at')<bdi dir="ltr">{{ $row['value'] }}</bdi>@else{{ $row['value'] }}@endif</dd>
                @if($workStage==='ready' && !$workRecordStale)<button type="button" class="sa-draft-edit" aria-label="اصلاح {{ $row['label'] }}" wire:click="editWorkField('{{ $row['field'] }}')" wire:loading.attr="disabled">اصلاح</button>@endif
            </div>
        @endforeach
        </dl>
    @endif
    @if($workStage==='ready'&&!$workRecordStale)
        <p class="sa-muted">{{ match($workDraft['kind']) {
            'extension'=>'فقط درخواست تمدید ثبت می‌شود؛ مهلت فعلی تا تصمیم صادرکننده تغییر نمی‌کند.',
            'receive'=>'دریافت دستور ثبت می‌شود؛ هنوز اجرای کار شروع نمی‌شود.',
            'start'=>'وضعیت دستور به در حال انجام تغییر می‌کند.',
            'submit'=>'نتیجه برای بررسی مقام مجاز ثبت می‌شود؛ دستور خودکار بسته نمی‌شود. چک‌لیست و زیرکارهای باز باید کامل باشند.',
            'approve'=>'با تأیید مقام صادرکننده، دستور به‌صورت نهایی بسته می‌شود.',
            'return'=>'گزارش برای اصلاح به مسئول اجرا برمی‌گردد؛ دستور بسته نمی‌شود.',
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
