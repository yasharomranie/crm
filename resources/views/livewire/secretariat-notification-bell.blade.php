<div class="sn-root" @if($allowed) wire:poll.30s.visible @endif dir="rtl">
@if($allowed)
    <style>
    .sn-root,.sn-root *,.sn-layer,.sn-layer *{box-sizing:border-box}
    .sn-root{position:relative;display:flex;align-items:center;justify-content:center;flex:0 0 auto;color:#392948;font-family:inherit;min-width:0}
    .dark .sn-root{color:#f4efff}
    .sn-bell{appearance:none;display:inline-grid;place-items:center;position:relative;width:44px;height:44px;flex:0 0 44px;border:1px solid #e1d7ec;border-radius:13px;background:#fff;color:#654393;cursor:pointer;padding:0;line-height:1;isolation:isolate}
    .sn-bell svg{display:block;width:23px;height:23px;flex:none}
    .dark .sn-bell{background:#292134;color:#e0c9ff;border-color:#554969}
    .sn-bell:hover,.sn-bell[aria-expanded=true]{background:#f2eafb}.dark .sn-bell:hover,.dark .sn-bell[aria-expanded=true]{background:#3d2c50}
    .sn-bell:focus-visible,.sn-action:focus-visible{outline:2px solid #7855b4;outline-offset:2px}
    .sn-bell:has(.sn-badge) svg{transform:translate(-3px,3px)}
    .sn-badge{position:absolute;inset-block-start:1px;inset-inline-start:1px;background:#c82d48;color:white;border:1.5px solid #fff;line-height:1;height:18px;min-width:18px;max-width:31px;padding:2px 3px;border-radius:999px;font-size:10px;font-weight:800;display:flex;align-items:center;justify-content:center;white-space:nowrap;pointer-events:none;z-index:1}
    .dark .sn-badge{border-color:#292134}
    /* The teleported layer is outside sticky/overflowing Filament toolbar containers. */
    .sn-layer{position:fixed;inset:0;z-index:2147483002;pointer-events:none;color:#392948;direction:rtl;font-family:inherit}
    .dark .sn-layer,.dark .sn-layer .sn-head strong,.dark .sn-layer .sn-row p,.dark .sn-layer .sn-action:not(.sn-primary),.dark .sn-layer .sn-empty{color:#f5eef9!important}
    .dark .sn-bell svg{stroke:#e0c9ff}
    .sn-backdrop{position:absolute;inset:0;width:100%;height:100%;appearance:none;border:0;background:transparent;pointer-events:auto;cursor:default}
    .sn-pop{position:fixed;left:var(--sn-left,12px);top:var(--sn-top,70px);width:min(390px,calc(100vw - 24px));max-height:min(65vh,520px,calc(100dvh - var(--sn-top,70px) - 16px));pointer-events:auto;display:flex;flex-direction:column;overflow:hidden;background:#fff;border:1px solid #e3d9ec;border-radius:18px;box-shadow:0 12px 35px #32254a26;text-align:right;min-width:0}
    .dark .sn-pop{background:#292134;border-color:#574664;box-shadow:0 12px 35px #0006}
    .sn-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 15px;border-bottom:1px solid #e6deed;flex:0 0 auto}
    .dark .sn-head{border-color:#574664}.sn-head>div{min-width:0}.sn-head strong{display:block;font-size:16px;line-height:1.5;overflow-wrap:anywhere}.sn-head p{margin:2px 0 0}.sn-muted{font-size:12px;color:#72637f;line-height:1.65;overflow-wrap:anywhere}.dark .sn-muted{color:#ccbddd}
    .sn-close{appearance:none;flex:none;width:44px;height:44px;display:grid;place-items:center;border:1px solid #e1d7ec;border-radius:50%;background:#faf7fd;color:#593080;cursor:pointer;font-size:21px;line-height:1}.dark .sn-close{background:#3c2c50;color:#e0c9ff;border-color:#574664}
    .sn-list{min-height:0;min-width:0;flex:1 1 auto;padding:10px;overflow:auto;overscroll-behavior:contain;display:flex;flex-direction:column;gap:9px;scrollbar-width:thin}
    .sn-row{display:flex;flex-direction:column;gap:8px;padding:12px;border:1px solid #e6deed;border-radius:13px;background:#fff;overflow-wrap:anywhere;min-width:0}
    .sn-row p{font-size:14px;font-weight:550;line-height:1.8;margin:0;white-space:normal;overflow-wrap:anywhere}.sn-unread{border-inline-start:3px solid #b78a25;background:#fffaf0}.dark .sn-row{background:#30253d;border-color:#574664}.dark .sn-unread{background:#3b3038;border-inline-start-color:#edbc68}
    .sn-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,108px),1fr));align-items:stretch;gap:7px;min-width:0}.sn-action{appearance:none;border:1px solid #ddd0e9;border-radius:10px;min-height:44px;padding:8px 10px;font-size:13px;font-weight:650;color:inherit;background:transparent;cursor:pointer;line-height:1.5;white-space:normal;overflow-wrap:anywhere;text-align:center;min-width:0}.dark .sn-action{border-color:#6b567c}
    .sn-primary{background:#654393;color:#fff;border-color:#654393}.dark .sn-primary{background:#7049a4;border-color:#7049a4}.sn-action:disabled{opacity:.55;cursor:not-allowed}.sn-more{width:100%;flex:none}
    .sn-empty{margin:0;padding:16px;background:#f8f5fb;border-radius:12px;font-size:13px;line-height:1.8}.dark .sn-empty{background:#352941}
    @media(max-width:767px){
        .sn-backdrop{background:#26163a32}.sn-pop{left:8px!important;right:8px!important;top:var(--sn-top,68px);width:auto!important;max-height:calc(100dvh - var(--sn-top,68px) - max(10px,env(safe-area-inset-bottom,0px)));border-radius:18px}
        .sn-list{padding:9px 10px calc(10px + env(safe-area-inset-bottom,0px))}.sn-head{padding:11px 12px}.sn-row{padding:10px 11px}
    }
    @media(max-width:350px){.sn-head strong{font-size:15px}.sn-bell{width:42px;height:42px;flex-basis:42px}.sn-badge{font-size:9px}.sn-actions{gap:6px}.sn-action{font-size:12px}}
    </style>
    <button id="secretariat-notifications-trigger" class="sn-bell" type="button" wire:click="toggle" aria-expanded="{{ $open ? 'true':'false' }}" aria-controls="secretariat-notifications-popover" aria-label="اعلان‌های دبیرخانه، {{ $unread }} خوانده‌نشده" title="اعلان‌های دبیرخانه">
        <svg aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
        @if($unread>0)<span class="sn-badge" aria-hidden="true" dir="ltr">{{ $unread>99?'99+':$unread }}</span>@endif
    </button>
    @if($open)
        @teleport('body')
        <div class="sn-layer" dir="rtl" wire:key="secretariat-notifications-layer"
             x-data="{ left: 12, top: 70, place() { const trigger = document.getElementById('secretariat-notifications-trigger'); if (!trigger) return; const rect = trigger.getBoundingClientRect(); const width = Math.min(390, window.innerWidth - 24); this.left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12)); this.top = Math.max(8, Math.round(rect.bottom + 9)); }, dismiss() { $wire.close(); document.getElementById('secretariat-notifications-trigger')?.focus({preventScroll:true}); } }"
             x-init="$nextTick(() => { place(); $refs.closeButton.focus({preventScroll:true}); })"
             x-bind:style="{ '--sn-left': left + 'px', '--sn-top': top + 'px' }"
             x-on:resize.window="place()" x-on:scroll.window="place()" x-on:keydown.escape.window.prevent="dismiss()">
            <button type="button" class="sn-backdrop" tabindex="-1" aria-hidden="true" aria-label="بستن اعلان‌ها" x-on:click="dismiss()"></button>
            <section class="sn-pop" id="secretariat-notifications-popover" role="region" aria-label="اعلان‌های دبیرخانه">
                <header class="sn-head"><div><strong>اعلان‌های دبیرخانه</strong><p class="sn-muted">{{ $unread }} اعلان خوانده‌نشده</p></div><button x-ref="closeButton" type="button" class="sn-close sn-action" x-on:click="dismiss()" aria-label="بستن">×</button></header>
                <div class="sn-list" tabindex="0" aria-label="فهرست اعلان‌ها">
                    @forelse($notices as $notice)
                        <article class="sn-row {{ $notice->read_at?'':'sn-unread' }}" wire:key="secretariat-notice-{{ $notice->id }}" data-unread="{{ $notice->read_at?'false':'true' }}">
                            <p>{{ $notice->data['message']??'اعلان جدید دبیرخانه' }}</p>
                            <span class="sn-muted"><bdi dir="ltr">{{ \Morilog\Jalali\Jalalian::fromCarbon($notice->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi> · {{ $notice->read_at?'خوانده‌شده':'جدید' }}</span>
                            <div class="sn-actions">
                                <button class="sn-action sn-primary" type="button" wire:click="openNotification('{{ $notice->id }}')" wire:loading.attr="disabled">{{ $notice->type===\App\Notifications\SecretariatDirectiveReminder::class?'باز کردن دستور':'باز کردن گزارش' }}</button>
                                @if(!$notice->read_at)<button type="button" class="sn-action" wire:click="markRead('{{ $notice->id }}')" wire:loading.attr="disabled">خواندم</button>@endif
                            </div>
                        </article>
                    @empty <p class="sn-empty">هنوز اعلان داخلی مجازی برای شما ثبت نشده است.</p> @endforelse
                    @if($hasMore)<button type="button" class="sn-action sn-more" wire:click="more" wire:loading.attr="disabled">اعلان‌های بیشتر</button>@endif
                </div>
            </section>
        </div>
        @endteleport
    @endif
@endif
</div>
