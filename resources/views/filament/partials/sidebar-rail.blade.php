@if (\App\Models\PanelAppearanceSetting::flag('sidebar_collapsible') && ! request()->boolean('classic'))
    <style>
        /*
         * Collapsed sidebar (the icon rail on a desktop): one icon per module,
         * in menu order; hovering it opens the module's pages beside it - instead
         * of every page's icon. Turned off on «ظاهر پنل».
         */
        .pm-rail-group {
            display: none;
            position: relative;
        }

        html.pm-rail .pm-rail-group {
            display: flex;
            justify-content: center;
            padding-block: 0.125rem;
        }

        html.pm-rail .pm-rail-group > a {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 0.75rem;
            color: inherit;
            transition: background-color 0.15s ease;
        }

        html.pm-rail .pm-rail-group > a:hover {
            background: rgba(99, 102, 241, 0.1);
        }

        html.pm-rail .pm-rail-svg {
            width: 1.5rem;
            height: 1.5rem;
        }

        /* Only modules that got a rail icon lose their items; ungrouped pages (the dashboard) stay as they are. */
        html.pm-rail .fi-sidebar-group.pm-rail-has .fi-sidebar-group-items,
        html.pm-rail .fi-sidebar-group.pm-rail-has .fi-sidebar-group-btn,
        html.pm-rail .fi-sidebar-group.pm-rail-has .fi-sidebar-group-label {
            display: none !important;
        }

        html.pm-rail .fi-sidebar-group:has(.fi-sidebar-item.fi-active) > .pm-rail-group > a {
            background: rgba(99, 102, 241, 0.14);
            box-shadow: inset 0 0 0 1px rgba(99, 102, 241, 0.3);
            color: rgb(79, 70, 229);
        }

        /* Hover flyout: the module's pages open beside the icon. */
        .pm-rail-flyout {
            display: none;
            position: fixed;
            z-index: 60;
            padding: 0 0.5rem;
        }

        /* The flyout lives on <body> (a sidebar with a transform or blur would offset a fixed child) and is opened by the script. */
        html.pm-rail .pm-rail-flyout.pm-open {
            display: block;
        }

        .pm-rail-flyout-box {
            min-width: 14rem;
            max-width: 20rem;
            max-height: calc(100vh - 1rem);
            overflow-y: auto;
            padding: 0.5rem;
            border-radius: 0.875rem;
            border: 1px solid rgba(99, 102, 241, 0.18);
            background: #fff;
            color: #1f2937;
            box-shadow: 0 18px 44px -12px rgba(30, 27, 75, 0.35);
        }

        .dark .pm-rail-flyout-box {
            background: #111827;
            color: #f3f4f6;
            border-color: rgba(129, 140, 248, 0.28);
        }

        .pm-rail-flyout-title {
            padding: 0.375rem 0.625rem 0.5rem;
            font-size: 0.75rem;
            font-weight: 700;
            opacity: 0.65;
        }

        .pm-rail-flyout-box a {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            width: auto;
            height: auto;
            padding: 0.5rem 0.625rem;
            border-radius: 0.625rem;
            font-size: 0.875rem;
            color: inherit;
            text-decoration: none;
        }

        .pm-rail-flyout-box a:hover {
            background: rgba(99, 102, 241, 0.1);
        }

        .pm-rail-flyout-box a.pm-active {
            background: rgba(99, 102, 241, 0.16);
            font-weight: 700;
        }

        .pm-rail-flyout-box svg {
            flex: none;
            width: 1.25rem;
            height: 1.25rem;
        }
    </style>
    <script type="application/json" id="pm-group-icons">{!! json_encode(\App\Filament\Support\NavigationGroupIcons::svgs(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <script>
        document.addEventListener('alpine:initialized', () => {
            const store = window.Alpine?.store('sidebar');

            if (! store) {
                return;
            }

            let icons = {};

            try {
                icons = JSON.parse(document.getElementById('pm-group-icons')?.textContent ?? '{}');
            } catch (error) {
                icons = {};
            }

            const fallbackIcon = Object.values(icons)[0] ?? '';

            const labelOf = (element) => (element.dataset.groupLabel
                ?? element.querySelector('.fi-sidebar-group-label')?.textContent
                ?? '').trim();

            let closeTimer = null;

            const closeAll = (except = null) => {
                document.querySelectorAll('.pm-rail-flyout.pm-open').forEach((open) => {
                    if (open !== except) {
                        open.classList.remove('pm-open');
                    }
                });
            };

            // One icon button per module, built once; shown only while the rail is on.
            document.querySelectorAll('.fi-sidebar-group').forEach((group) => {
                const label = labelOf(group);
                const firstLink = group.querySelector('.fi-sidebar-group-items a[href]');

                if (label === '' || ! firstLink || group.querySelector('.pm-rail-group')) {
                    return;
                }

                const holder = document.createElement('div');
                holder.className = 'pm-rail-group';

                const link = document.createElement('a');
                link.href = firstLink.href;
                link.setAttribute('aria-label', label);
                link.innerHTML = icons[label] ?? fallbackIcon;

                holder.append(link);

                // The module's pages, copied from the open sidebar, shown on hover.
                const flyout = document.createElement('div');
                flyout.className = 'pm-rail-flyout';

                const box = document.createElement('div');
                box.className = 'pm-rail-flyout-box';

                const title = document.createElement('div');
                title.className = 'pm-rail-flyout-title';
                title.textContent = label;
                box.append(title);

                group.querySelectorAll('.fi-sidebar-group-items .fi-sidebar-item').forEach((item) => {
                    const source = item.querySelector('a[href]');

                    if (! source) {
                        return;
                    }

                    const entry = document.createElement('a');
                    entry.href = source.href;
                    entry.className = item.classList.contains('fi-active') ? 'pm-active' : '';

                    const icon = source.querySelector('svg');

                    if (icon) {
                        entry.append(icon.cloneNode(true));
                    }

                    const text = document.createElement('span');
                    text.textContent = (item.querySelector('.fi-sidebar-item-label')?.textContent ?? source.textContent ?? '').trim();
                    entry.append(text);
                    box.append(entry);
                });

                flyout.append(box);
                document.body.append(flyout);

                // Opening/closing with a short delay, so the mouse can travel from the icon to the flyout.
                const open = () => {
                    clearTimeout(closeTimer);
                    closeAll(flyout);

                    const rect = holder.getBoundingClientRect();
                    const rtl = getComputedStyle(document.documentElement).direction === 'rtl';

                    flyout.style.top = `${rect.top}px`;
                    flyout.style.left = rtl ? 'auto' : `${rect.right}px`;
                    flyout.style.right = rtl ? `${window.innerWidth - rect.left}px` : 'auto';
                    flyout.classList.add('pm-open');

                    const overflow = flyout.getBoundingClientRect().bottom - window.innerHeight + 8;

                    if (overflow > 0) {
                        flyout.style.top = `${Math.max(8, rect.top - overflow)}px`;
                    }
                };

                const scheduleClose = () => {
                    clearTimeout(closeTimer);
                    closeTimer = setTimeout(() => flyout.classList.remove('pm-open'), 180);
                };

                holder.addEventListener('mouseenter', open);
                holder.addEventListener('focusin', open);
                holder.addEventListener('mouseleave', scheduleClose);
                holder.addEventListener('focusout', scheduleClose);
                flyout.addEventListener('mouseenter', () => clearTimeout(closeTimer));
                flyout.addEventListener('mouseleave', scheduleClose);

                group.classList.add('pm-rail-has');
                group.prepend(holder);
            });

            const desktop = window.matchMedia('(min-width: 1024px)');

            const apply = () => {
                document.documentElement.classList.toggle('pm-rail', desktop.matches && store.isOpen === false);
                closeAll();
            };

            window.Alpine.effect(apply);
            desktop.addEventListener('change', apply);
            window.addEventListener('resize', () => closeAll());
        });
    </script>
@endif
