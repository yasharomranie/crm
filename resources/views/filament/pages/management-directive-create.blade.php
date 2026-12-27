<x-filament-panels::page>
    <x-filament::section>
        <form wire:submit="issue" style="display:grid;gap:1.25rem" dir="rtl">
            {{ $this->form }}
            <div style="display:flex;flex-wrap:wrap;gap:.75rem">
                <x-filament::button type="submit">صدور دستور</x-filament::button>
                <x-filament::button type="button" color="gray" wire:click="saveDraft">ذخیره پیش‌نویس</x-filament::button>
            </div>
        </form>
    </x-filament::section>
    @include('filament.pages.partials.secretariat-training-play',['trainingSection'=>'create'])
</x-filament-panels::page>
