<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="text-sm text-gray-600 dark:text-gray-300">
            @foreach ($this->moduleCounts() as $label => $count)
                <div>بستهٔ {{ $label }}: {{ $count }} ماژول را باز می‌کند.</div>
            @endforeach
        </div>

        <x-filament::button type="submit">
            ذخیره بسته
        </x-filament::button>
    </form>
</x-filament-panels::page>
