<div class="sn-root" @if($allowed) wire:poll.30s.visible @endif dir="rtl">
@if($allowed)
    <style>
    .sn-root,.sn-root *{box-sizing:border-box}.sn-root{position:relative;display:flex;align-items:center;flex:none;color:#29243c;font-family:inherit}
    .dark .sn-root{color:#f4efff}
    .sn-bell{appearance:none;display:inline-grid;place-items:center;position:relative;min-width:42px;min-height:42px;border:1px solid #d6cee2;border-radius:12px;background:#fff;color:#5e409d;cursor:pointer}
    .dark .sn-bell{background:#262138;color:#d4c4ff;border-color:#554969}
    .sn-bell:hover,.sn-bell:focus-visible{outline:2px solid #7855b4;outline-offset:2px}
    .sn-badge{position:absolute;inset:auto auto 27px 26px;background:#d52c43;color:white;border:2px solid #fff;line-height:1;height:21px;min-width:21px;padding:2px 3px;border-radius:999px;font-size:10px;font-weight:800;display:grid;place-items:center}
    .sn-pop{position:absolute;inset-inline-end:0;top:calc(100% + 9px);width:min(380px,calc(100vw - 24px));max-height:min(65vh,520px);overflow:auto;background:white;border:1px solid #d8d1e4;border-radius:14px;box-shadow:0 12px 35px #32254a26;z-index:2000;padding:12px;text-align:right}
    .dark .sn-pop{background:#262138;border-color:#514663;box-shadow:0 12px 35px #0006}
    .sn-head{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:3px 4px 10px;border-bottom:1px solid #d8d1e4}
    .sn-head strong{font-size:15px}.sn-muted{font-size:12px;opacity:.76;line-height:1.75}.sn-row{display:flex;flex-direction:column;gap:7px;padding:12px 5px;border-bottom:1px solid #d8d1e4;overflow-wrap:anywhere}
    .sn-row p{font-size:13px;font-weight:500;line-height:1.85;margin:0}.sn-unread{border-inline-start:3px solid #b78a25;padding-inline-start:10px;background:#fbf8f0}.dark .sn-unread{background:#3a3042}
    .sn-actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px}.sn-action{appearance:none;border:1px solid #b6a8cb;border-radius:8px;min-height:38px;padding:7px 10px;font-size:12px;color:inherit;background:transparent;cursor:pointer}.sn-action:hover,.sn-action:focus-visible{outline:2px solid #7855b4;outline-offset:1px}
    .sn-primary{background:#6744a1;color:#fff;border-color:#6744a1}.sn-empty{margin:12px 0;padding:12px;background:#f8f5fb;border-radius:8px;font-size:13px;line-height:1.8}.dark .sn-empty{background:#302940}
    @media(max-width:600px){.sn-pop{position:fixed;inset-inline-end:12px;top:78px;width:calc(100vw - 24px);max-height:65vh}.sn-bell{min-width:38px;min-height:38px}.sn-badge{inset:auto auto 24px 24px}}
    </style>
    <button class="sn-bell" type="button" wire:click="toggle" aria-expanded="{{ $open ? 'true':'false' }}" aria-controls="secretariat-notifications-popover" aria-label="اعلان‌های دبیرخانه، {{ $unread }} خوانده‌نشده" title="اعلان‌های دبیرخانه">
        <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
        @if($unread>0)<span class="sn-badge" aria-hidden="true">{{ $unread>99?'99+':$unread }}</span>@endif
    </button>
    @if($open)
    <section class="sn-pop" id="secretariat-notifications-popover" role="region" aria-label="اعلان‌های دبیرخانه" x-data x-on:keydown.escape.window="$wire.close()">
        <header class="sn-head"><div><strong>اعلان‌های دبیرخانه</strong><p class="sn-muted">{{ $unread }} اعلان خوانده‌نشده</p></div><button type="button" class="sn-action" wire:click="close" aria-label="بستن">×</button></header>
        @forelse($notices as $notice)
            <article class="sn-row {{ $notice->read_at?'':'sn-unread' }}" wire:key="secretariat-notice-{{ $notice->id }}">
                <p>{{ $notice->data['message']??'اعلان جدید دبیرخانه' }}</p>
                <span class="sn-muted">{{ \Morilog\Jalali\Jalalian::fromCarbon($notice->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }} · {{ $notice->read_at?'خوانده‌شده':'جدید' }}</span>
                <div class="sn-actions">
                    <button class="sn-action sn-primary" type="button" wire:click="openNotification('{{ $notice->id }}')" wire:loading.attr="disabled">{{ $notice->type===\App\Notifications\SecretariatDirectiveReminder::class?'باز کردن دستور':'باز کردن گزارش' }}</button>
                    @if(!$notice->read_at)<button class="sn-action" type="button" wire:click="markRead('{{ $notice->id }}')" wire:loading.attr="disabled">خواندم</button>@endif
                </div>
            </article>
        @empty <p class="sn-empty">هنوز اعلان داخلی مجازی برای شما ثبت نشده است.</p> @endforelse
        @if($hasMore)<button type="button" class="sn-action" wire:click="more" wire:loading.attr="disabled">اعلان‌های بیشتر</button>@endif
    </section>
    @endif
@endif
</div>
