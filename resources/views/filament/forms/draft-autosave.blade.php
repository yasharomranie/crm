{{--
    Draft autosave: the form page's autosaveDraft() runs every minute (it does
    nothing while the form is empty or unchanged) and draftStatusText says when
    the draft was last stored. wire:poll is bound to the page's own Livewire
    component, so no extra route or JavaScript is needed.
--}}
<div wire:poll.60s="autosaveDraft" class="text-xs text-gray-500 dark:text-gray-400" aria-live="polite">
    <span x-data x-text="$wire.draftStatusText || 'پیش‌نویس هر یک دقیقه خودکار ذخیره می‌شود.'"></span>
</div>
