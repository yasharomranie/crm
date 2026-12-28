@if(auth()->check() && \App\Filament\Pages\ManagementSecretariatDashboard::canAccess())
    @livewire('secretariat-navigation-indicator')
@endif
