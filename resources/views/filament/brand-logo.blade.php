{{--
    The panel's brand mark: the approved triangular mascot shared everywhere
    (resources/views/livewire/ai-assistant-widget.blade.php,
    resources/views/welcome.blade.php) at a small, static topbar size,
    next to the FarsiWP wordmark and its English tagline. Rendered inline
    with plain style="" attributes rather than a class-based <style> block
    or Tailwind utilities - this partial gets embedded wherever Filament's
    own logo component is used (the login page and every panel topbar), so
    it needs to be fully self-contained regardless of which CSS bundle
    happens to be loaded on that particular page.
--}}
<div style="display:flex; align-items:center; gap:.5rem; direction:ltr;">
    <x-farsiwp-mascot :size="32" />
    <span style="display:flex; flex-direction:column; line-height:1.2;">
        <span style="font-weight:800; font-size:.95rem; white-space:nowrap;">
            <span style="color:#57534e;">Farsi</span><span style="color:#d97706;">WP</span>
        </span>
        <span style="font-size:.5rem; color:#a8a29e; white-space:nowrap;">Fully Automated Relationship &amp; System Intelligence, Word Pipeline</span>
    </span>
</div>

