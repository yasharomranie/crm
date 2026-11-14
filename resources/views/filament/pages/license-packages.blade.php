<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="text-sm text-gray-600 dark:text-gray-300">
            @foreach ($this->moduleCounts() as $label => $count)
                <div>بستهٔ {{ $label }}: {{ $count }} ماژول را باز می‌کند.</div>
            @endforeach
        </div>

        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit">
                ذخیره
            </x-filament::button>

            <x-filament::button type="button" color="gray" wire:click="resetToDefaults" wire:confirm="تغییرات شما در محتوای بسته‌ها پاک می‌شود و پیش‌فرض برمی‌گردد. ادامه می‌دهید؟">
                برگشت محتوای بسته‌ها به پیش‌فرض
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
