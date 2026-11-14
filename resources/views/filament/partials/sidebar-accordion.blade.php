@if (\App\Models\PanelAppearanceSetting::flag('sidebar_accordion') && ! request()->boolean('classic'))
    <script>
        /*
         * Only the sidebar group of the page you are on stays open; opening
         * another group closes the rest. Turned off on «ظاهر پنل».
         */
        document.addEventListener('alpine:initialized', () => {
            const store = window.Alpine?.store('sidebar');

            if (! store || ! Array.isArray(store.collapsedGroups)) {
                return;
            }

            const labelOf = (element) => (element.dataset.groupLabel
                ?? element.querySelector('.fi-sidebar-group-label')?.textContent
                ?? '').trim();

            const groups = () => [...document.querySelectorAll('.fi-sidebar-group')]
                .map((element) => ({ element, label: labelOf(element) }))
                .filter((group) => group.label !== '');

            const all = groups();

            if (all.length === 0) {
                return;
            }

            const active = all.find((group) => group.element.querySelector('.fi-sidebar-item.fi-active'));

            store.collapsedGroups = all.filter((group) => group !== active).map((group) => group.label);

            const toggle = store.toggleCollapsedGroup?.bind(store);

            if (toggle) {
                store.toggleCollapsedGroup = (label) => {
                    toggle(label);

                    if (! store.collapsedGroups.includes(label)) {
                        store.collapsedGroups = groups().map((group) => group.label).filter((other) => other !== label);
                    }
                };
            }
        });
    </script>
@endif
