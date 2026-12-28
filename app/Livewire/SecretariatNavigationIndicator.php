<?php

namespace App\Livewire;

use App\Filament\Pages\ManagementSecretariatDashboard;
use Livewire\Attributes\On;
use Livewire\Component;

class SecretariatNavigationIndicator extends Component
{
    #[On('secretariat-inbox-changed')]
    public function refreshBadge(): void
    {
        // Recompute from the authenticated user's current authorized work on each render.
    }

    public function render()
    {
        return view('livewire.secretariat-navigation-indicator',[
            'count'=>ManagementSecretariatDashboard::pendingNavigationCount(),
        ]);
    }
}
