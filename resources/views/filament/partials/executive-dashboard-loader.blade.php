@if (\App\Models\PanelAppearanceSetting::flag('modern_dashboard'))
    <script src="{{ asset('js/executive-dashboard.js') }}?v={{ @filemtime(public_path('js/executive-dashboard.js')) }}"
            data-echarts="{{ asset('vendor/echarts/echarts.min.js') }}?v={{ @filemtime(public_path('vendor/echarts/echarts.min.js')) }}" defer></script>
@endif
