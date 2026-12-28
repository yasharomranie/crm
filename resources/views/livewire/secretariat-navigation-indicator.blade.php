<div wire:poll.30s data-secretariat-count="{{ $count }}" hidden aria-hidden="true"></div>
@script
<script>
    const indicator = $wire.$el;
    let scheduled = false;
    const labelText = 'دبیرخانه هوشمند مدیریت';
    const renderBadge = () => {
        scheduled = false;
        if (!indicator.isConnected) return;
        const count = Number(indicator.dataset.secretariatCount || 0);
        const text = new Intl.NumberFormat('fa-IR', {useGrouping:false}).format(count);
        document.querySelectorAll('.fi-sidebar-group').forEach(group => {
            const label = group.querySelector('.fi-sidebar-group-label');
            const name = (group.dataset.groupLabel ?? label?.textContent ?? '').trim();
            if (name !== labelText) return;
            const mounts = [
                [label?.parentElement, 'secretariat-group-badge', false],
                [group.querySelector('.pm-rail-group > a'), 'secretariat-rail-badge', true],
            ];
            mounts.forEach(([mount, cls, compact]) => {
                if (!mount) return;
                let badge = mount.querySelector('.' + cls);
                if (count < 1) { badge?.remove(); return; }
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = cls;
                    badge.style.cssText = 'display:inline-flex;align-items:center;justify-content:center;min-width:1.55rem;height:1.55rem;padding:0 .3rem;border-radius:999px;background:#b91c1c;color:#fff;font-size:.75rem;font-weight:700;line-height:1;flex:none;margin-inline-start:.35rem;';
                    if (compact) {
                        mount.style.position = 'relative';
                        badge.style.cssText += 'position:absolute;inset-block-start:0;inset-inline-end:0;z-index:1;margin:0;';
                    }
                    mount.append(badge);
                }
                if (badge.textContent !== text) {
                    badge.textContent = text;
                    badge.title = text + ' دستور منتظر دریافت';
                    badge.setAttribute('aria-label', text + ' دستور منتظر دریافت');
                }
            });
        });
    };
    const schedule = () => {
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(renderBadge);
    };
    // Update when Livewire refreshes the count, or when the sidebar/rail is rebuilt.
    const observer = new MutationObserver(schedule);
    observer.observe(document.body, {subtree:true, childList:true, attributes:true, attributeFilter:['data-secretariat-count']});
    document.addEventListener('livewire:navigating', () => observer.disconnect(), {once:true});
    schedule();
</script>
@endscript
