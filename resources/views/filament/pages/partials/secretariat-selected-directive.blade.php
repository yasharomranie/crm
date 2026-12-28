<div id="secretariat-directive-detail" wire:key="selected-directive-{{ $directive->public_id }}" tabindex="-1" style="scroll-margin-top:6rem;outline-offset:3px" aria-label="جزئیات دستور">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem;gap:.5rem">
        <h2 class="font-semibold">جزئیات دستور</h2>
        <x-filament::button color="gray" size="sm" wire:click="closeDirective">بستن جزئیات</x-filament::button>
    </div>
    @if(($employeeView ?? false) && (int)$directive->assigned_to === (int)auth()->id())
        @include('filament.pages.partials.secretariat-worker-detail', ['directive' => $directive])
    @else
        @include('filament.pages.partials.management-directive-detail', ['directive' => $directive])
    @endif
</div>
