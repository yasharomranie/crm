@if($targetQuery && $askedCompany===$company)
<section class="sa-directive-draft" aria-label="وضعیت دستور منتخب">
    <strong>وضعیت دستور منتخب</strong>
    @forelse($targetRows as $record)
    <div class="sa-record" wire:key="target-{{ $record->public_id }}">
        <strong>{{ $record->title }}</strong>
        <span>{{ $record->status->label() }} · پیشرفت {{ $record->progress ?? 0 }}٪</span>
        <span>مسئول: {{ $record->assignee?->name ?? 'تعیین نشده' }} | صادرکننده: {{ $record->issuer?->name ?? '—' }}</span>
        <span>مهلت: @if($record->due_at)<bdi dir="ltr">{{ \Morilog\Jalali\Jalalian::fromCarbon($record->due_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi>@else تعیین نشده @endif</span>
        <small>آخرین رویداد: @if($record->events_max_occurred_at)<bdi dir="ltr">{{ \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($record->events_max_occurred_at)->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi>@else ثبت نشده @endif</small>
        <small>شناسه: <bdi dir="ltr">{{ $record->public_id }}</bdi></small>
        <div class="sa-draft-actions">
            @if(!$targetId)<button type="button" wire:click="chooseTargetDirective('{{ $record->public_id }}')" wire:loading.attr="disabled">انتخاب این دستور</button>@endif
            @if(\App\Filament\Pages\ManagementSecretariatDashboard::canAccess())<a href="{{ \App\Filament\Pages\ManagementSecretariatDashboard::getUrl(['directive'=>$record->public_id]) }}">مشاهده تاریخچه</a>@endif
            @if($targetId && $canFollowup && !$targetPreviewVisible && $record->assignee && in_array($record->status->value,\App\Domain\ManagementSecretariat\SecretariatAgentFollowup::ACTIVE,true))
            <button type="button" wire:click="prepareTargetFollowup" wire:loading.attr="disabled">پیش‌نمایش پیگیری داخلی</button>
            @endif
        </div>
    </div>
    @empty<p class="sa-muted">دستور قابل نمایش نیست یا دسترسی آن تغییر کرده است.</p>@endforelse
    @if($targetPreviewVisible)
        <div class="sa-model"><strong>پیش‌نمایش پیگیری داخلی</strong><p>دستور: {{ $followupPreview['title'] }}<br>گیرنده: {{ $followupPreview['recipient'] }}<br>فقط کارتابل داخلی، در ساعات مجاز و حداکثر یک بار در روز.</p>
            <div class="sa-draft-actions"><button class="sa-draft-confirm" type="button" wire:click="confirmFollowup" wire:loading.attr="disabled">تأیید و ثبت یادآوری</button><button type="button" wire:click="cancelFollowup" wire:loading.attr="disabled">لغو</button></div>
        </div>
    @endif
</section>
@endif
