@if($draftStale)
    <p role="alert" class="sa-warning">پیش‌نویس در تب دیگری تغییر کرده است. صفحه را تازه‌سازی کنید تا نسخه تازه را ببینید.</p>
@elseif($draftStage)
<section class="sa-directive-draft" aria-label="پیش‌نویس دستور" wire:key="agent-directive-{{ $draft['revision'] }}">
    <div class="sa-draft-head"><strong>{{ $draftStage==='ready'?'پیش‌نمایش نهایی دستور':'در حال آماده‌سازی دستور' }}</strong><span>هنوز ثبت نشده</span></div>
    <p class="sa-muted">سازمان: {{ $companies[$company] ?? '—' }} | صادرکننده: {{ auth()->user()->name }}</p>
    @if($draftRows)
        <dl class="sa-draft-rows">
        @foreach($draftRows as $row)
            <div class="sa-draft-row"><dt>{{ $row['label'] }}</dt><dd>@if($row['field']==='due_at' && preg_match('/^\d{4}\//',$row['value']??''))<bdi dir="ltr">{{ $row['value'] }}</bdi>@else{{ $row['value'] ?: '—' }}@endif</dd>
                @if($draftStage==='ready')
                <button type="button" class="sa-draft-edit" wire:click="editDirectiveField('{{ $row['field'] }}')" wire:loading.attr="disabled" aria-label="اصلاح {{ $row['label'] }}">اصلاح</button>
                @endif
            </div>
        @endforeach
        </dl>
    @endif
    @if($draftOptions)
        <div class="sa-draft-options" aria-label="گزینه‌های مجاز">
            @foreach($draftOptions as $id=>$option)
            <button type="button" wire:key="agent-option-{{ $draftStage }}-{{ $id }}" wire:click="selectDirectiveOption('{{ $draftStage }}','{{ $id }}')" wire:loading.attr="disabled">{{ $option }}</button>
            @endforeach
        </div>
        @if(in_array($draftStage,['assigned_to','supervisor_id','commission_id','department_id'],true))
            <p class="sa-muted">نام کامل را در پیام بنویسید تا از میان همه گزینه‌های مجاز پیدا کنم. اگر نمی‌خواهید ناظر یا واحد مشخص کنید، «ندارد» بنویسید.</p>
        @endif
    @elseif($draftStage==='due_at' && ($draft['values']['route']??null)==='commission')
        <div class="sa-draft-options"><button type="button" wire:click="deferDirectiveDue" wire:loading.attr="disabled">موعد را کمیسیون تعیین کند</button></div>
    @endif
    @if($draftStage==='ready')
        <p class="sa-muted">با تأیید شما، دستور در همین سازمان {{ ($draft['values']['route']??null)==='commission'?'ثبت و به صف کمیسیون ارجاع می‌شود':'صادر و به کارتابل مسئول اضافه می‌شود' }}. این اقدام پیامک یا پیام بله ارسال نمی‌کند.</p>
        <div class="sa-draft-actions"><button type="button" class="sa-draft-confirm" wire:click="confirmDirective" wire:loading.attr="disabled">تأیید نهایی و ثبت دستور</button><button type="button" wire:click="cancelDirective" wire:loading.attr="disabled">لغو پیش‌نویس</button></div>
    @else
        <div class="sa-draft-actions"><button type="button" wire:click="cancelDirective" wire:loading.attr="disabled">لغو پیش‌نویس</button></div>
    @endif
</section>
@endif
@if($receipt)
<section class="sa-directive-draft sa-draft-result" role="status">
    <strong>ثبت موفق · {{ $receipt->status->label() }}</strong>
    <p>{{ $receipt->title }}</p>
    <small>شناسه دستور: <bdi dir="ltr">{{ $receipt->public_id }}</bdi></small>
    @if(\App\Filament\Pages\ManagementSecretariatDashboard::canAccess())
    <div class="sa-draft-actions"><a href="{{ \App\Filament\Pages\ManagementSecretariatDashboard::getUrl(['directive'=>$receipt->public_id]) }}">مشاهده دستور و تاریخچه</a></div>
    @endif
</section>
@endif
