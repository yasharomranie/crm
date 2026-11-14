<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit">
            ذخیره
        </x-filament::button>

        <div class="text-sm text-gray-600 dark:text-gray-300 space-y-1">
            <p>اگر ظاهر جدید جایی به‌هم ریخت و نتوانستید این صفحه را درست ببینید، آخر نشانی این صفحه عبارت <span dir="ltr">?classic=1</span> را اضافه کنید تا ظاهر قبلی نشان داده شود و بتوانید کلید را خاموش کنید.</p>
        </div>
    </form>
</x-filament-panels::page>
