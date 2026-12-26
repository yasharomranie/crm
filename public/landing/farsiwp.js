(() => {
    'use strict';
    const page = document.querySelector('.fw-page');
    const theme = document.getElementById('fw-theme');
    const applyTheme = (dark) => {
        page.dataset.theme = dark ? 'dark' : 'light';
        theme.setAttribute('aria-pressed', String(dark));
        theme.querySelector('span').textContent = dark ? '☀' : '☾';
    };
    let preference;
    try { preference = localStorage.getItem('farsiwp-landing-theme'); } catch (_) {}
    applyTheme(preference === 'dark');
    theme.addEventListener('click', () => {
        const dark = page.dataset.theme !== 'dark';
        applyTheme(dark);
        try { localStorage.setItem('farsiwp-landing-theme', dark ? 'dark' : 'light'); } catch (_) {}
    });
    const filters = [...document.querySelectorAll('[data-fw-filter]')];
    const modules = [...document.querySelectorAll('[data-fw-group]')];
    const status = document.getElementById('fw-filter-status');
    const select = (group) => {
        if (!filters.some(button => button.dataset.fwFilter === group)) return;
        filters.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.fwFilter === group)));
        let visible = 0;
        modules.forEach(module => {
            module.hidden = group !== 'all' && module.dataset.fwGroup !== group;
            if (!module.hidden) visible++;
        });
        status.textContent = visible.toLocaleString('fa-IR') + ' ماژول نمایش داده می‌شود.';
    };
    filters.forEach(button => button.addEventListener('click', () => select(button.dataset.fwFilter)));
    document.querySelectorAll('[data-fw-select]').forEach(link => link.addEventListener('click', () => select(link.dataset.fwSelect)));
})();
