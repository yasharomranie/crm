@php
    $useModernTheme = false;

    if (! request()->boolean('classic')) {
        try {
            $useModernTheme = \App\Models\PanelAppearanceSetting::current()->use_modern_theme;
        } catch (\Throwable) {
            $useModernTheme = false;
        }
    }
@endphp
@if ($useModernTheme)
    <link rel="stylesheet" href="{{ asset('css/panel-modern.css') }}?v={{ @filemtime(public_path('css/panel-modern.css')) }}">
@endif
