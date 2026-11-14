<?php

namespace App\Filament\Widgets;

use App\Domain\Dashboard\ExecutiveSnapshot;
use App\Models\PanelAppearanceSetting;
use Filament\Widgets\Widget;

/**
 * The animated, live management dashboard on top of the panel's home page:
 * count-up key figures plus ECharts gauges and charts that refresh by
 * themselves. Switched on/off on «ظاهر پنل»; every section only appears for a
 * user who may see its module (see ExecutiveSnapshot).
 */
class ExecutiveDashboardWidget extends Widget
{
    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.executive-dashboard';

    /**
     * @var array<string, mixed>
     */
    public array $snapshot = [];

    public static function canView(): bool
    {
        return auth()->check() && PanelAppearanceSetting::flag('modern_dashboard');
    }

    public function mount(): void
    {
        $this->snapshot = $this->buildSnapshot();
    }

    /**
     * Called every half minute by the page (wire:poll); the browser animates
     * the charts to the new numbers.
     */
    public function refreshSnapshot(): void
    {
        $this->snapshot = $this->buildSnapshot();

        $this->dispatch('executive-dashboard-updated', snapshot: $this->snapshot);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapshot(): array
    {
        return app(ExecutiveSnapshot::class)->forUser(auth()->user());
    }
}
