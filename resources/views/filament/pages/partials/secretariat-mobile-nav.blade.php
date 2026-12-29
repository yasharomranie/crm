@php
    $mobilePages = [
        ['dashboard', \App\Filament\Pages\ManagementSecretariatDashboard::class, \App\Filament\Pages\ManagementSecretariatDashboard::isEmployeeView() ? 'کارهای من' : 'داشبورد', 'heroicon-o-home'],
        ['assistant', \App\Filament\Pages\ManagementSecretariatAssistant::class, 'دبیر', 'heroicon-o-sparkles'],
        ['create', \App\Filament\Pages\ManagementDirectiveCreate::class, 'دستور جدید', 'heroicon-o-plus-circle'],
        ['reports', \App\Filament\Pages\ManagementSecretariatReports::class, 'گزارش‌ها', 'heroicon-o-chart-bar'],
        ['setup', \App\Filament\Pages\ManagementSecretariatSetup::class, 'تنظیمات', 'heroicon-o-cog-6-tooth'],
        ['training', \App\Filament\Pages\ManagementSecretariatTraining::class, 'آموزش', 'heroicon-o-play-circle'],
    ];
    $mobilePages = array_values(array_filter($mobilePages, static fn ($page) => $page[1]::canAccess()));
    $primaryPages = array_slice($mobilePages, 0, 4);
    $extraPages = array_slice($mobilePages, 4);
@endphp
@if(count($mobilePages) > 1)
    <nav class="sm-mobile-nav" aria-label="منوی سریع دبیرخانه" dir="rtl">
        @foreach($primaryPages as [$key, $page, $label, $icon])
            <a href="{{ $page::getUrl() }}" @if($active === $key) aria-current="page" @endif>
                <x-dynamic-component :component="$icon" class="sm-nav-icon" aria-hidden="true" />
                <span>{{ $label }}</span>
            </a>
        @endforeach
        @if($extraPages)
            <details class="sm-nav-more" @if(in_array($active,array_column($extraPages,0),true)) data-current="true" @endif>
                <summary aria-label="صفحات بیشتر"><x-heroicon-o-ellipsis-horizontal class="sm-nav-icon" aria-hidden="true" /><span>بیشتر</span></summary>
                <div class="sm-nav-popup">
                    @foreach($extraPages as [$key, $page, $label, $icon])
                        <a href="{{ $page::getUrl() }}" @if($active === $key) aria-current="page" @endif><x-dynamic-component :component="$icon" class="sm-nav-icon" aria-hidden="true" /><span>{{ $label }}</span></a>
                    @endforeach
                </div>
            </details>
        @endif
    </nav>
@endif
