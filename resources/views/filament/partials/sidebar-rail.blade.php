@if (\App\Models\PanelAppearanceSetting::flag('sidebar_collapsible') && ! request()->boolean('classic'))
    <style>
        /*
         * Collapsed sidebar (the icon rail on a desktop): one icon per module,
         * in menu order, instead of every page's icon. The icon shown is the
         * module's first page. Turned off on «ظاهر پنل».
         */
        html.pm-rail .fi-sidebar-group-items {
            display: flex !important;
            flex-direction: column;
            height: auto !important;
            overflow: visible !important;
            opacity: 1 !important;
        }

        html.pm-rail .fi-sidebar-group .fi-sidebar-group-items > .fi-sidebar-item:not(:first-child),
        html.pm-rail .fi-sidebar-sub-group-items {
            display: none !important;
        }

        html.pm-rail .fi-sidebar-group:has(.fi-sidebar-item.fi-active) > .fi-sidebar-group-items > .fi-sidebar-item:first-child .fi-sidebar-item-btn {
            background: rgba(99, 102, 241, 0.14);
            box-shadow: inset 0 0 0 1px rgba(99, 102, 241, 0.3);
        }
    </style>
    <script>
        document.addEventListener('alpine:initialized', () => {
            const store = window.Alpine?.store('sidebar');

            if (! store) {
                return;
            }

            const desktop = window.matchMedia('(min-width: 1024px)');

            const labelOf = (element) => (element.dataset.groupLabel
                ?? element.querySelector('.fi-sidebar-group-label')?.textContent
                ?? '').trim();

            const apply = () => {
                const rail = desktop.matches && store.isOpen === false;

                document.documentElement.classList.toggle('pm-rail', rail);

                if (! rail) {
                    return;
                }

                document.querySelectorAll('.fi-sidebar-group').forEach((group) => {
                    const first = group.querySelector('.fi-sidebar-group-items > .fi-sidebar-item a, .fi-sidebar-group-items > .fi-sidebar-item button');
                    const label = labelOf(group);

                    if (first && label !== '') {
                        first.setAttribute('title', label);
                        first.setAttribute('aria-label', label);
                    }
                });
            };

            window.Alpine.effect(apply);
            desktop.addEventListener('change', apply);
        });
    </script>
@endif
