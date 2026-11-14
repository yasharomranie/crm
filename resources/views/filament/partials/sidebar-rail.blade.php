@if (\App\Models\PanelAppearanceSetting::flag('sidebar_collapsible') && ! request()->boolean('classic'))
    <style>
        /*
         * Collapsed sidebar (the icon rail on a desktop): one icon per module,
         * in menu order, with the module's name on hover - instead of every
         * page's icon. Turned off on «ظاهر پنل».
         */
        .pm-rail-group {
            display: none;
        }

        html.pm-rail .pm-rail-group {
            display: flex;
            justify-content: center;
            padding-block: 0.125rem;
        }

        html.pm-rail .pm-rail-group a {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 0.75rem;
            color: inherit;
            transition: background-color 0.15s ease;
        }

        html.pm-rail .pm-rail-group a:hover {
            background: rgba(99, 102, 241, 0.1);
        }

        html.pm-rail .pm-rail-svg {
            width: 1.5rem;
            height: 1.5rem;
        }

        html.pm-rail .fi-sidebar-group-items,
        html.pm-rail .fi-sidebar-group-btn,
        html.pm-rail .fi-sidebar-group-label {
            display: none !important;
        }

        html.pm-rail .fi-sidebar-group:has(.fi-sidebar-item.fi-active) > .pm-rail-group a {
            background: rgba(99, 102, 241, 0.14);
            box-shadow: inset 0 0 0 1px rgba(99, 102, 241, 0.3);
            color: rgb(79, 70, 229);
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
                link.title = label;
                link.setAttribute('aria-label', label);
                link.innerHTML = icons[label] ?? fallbackIcon;

                holder.append(link);
                group.prepend(holder);
            });

            const desktop = window.matchMedia('(min-width: 1024px)');

            const apply = () => {
                document.documentElement.classList.toggle('pm-rail', desktop.matches && store.isOpen === false);
            };

            window.Alpine.effect(apply);
            desktop.addEventListener('change', apply);
        });
    </script>
@endif
