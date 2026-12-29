<x-filament-panels::page>
    <div class="secretariat-app" dir="rtl" data-secretariat-page="create">
        @include('filament.pages.partials.secretariat-mobile-styles')
        <div class="sm-content">
    <div class="secretariat-management-ui" dir="rtl">
        @include('filament.pages.partials.secretariat-management-styles')
        <div class="sm-card">
            <h2 class="sm-intro">صدور دستور مدیریت</h2>
            <p class="sm-help">فرم را در سه مرحله تکمیل کنید. فیلدهای علامت‌دار الزامی‌اند. برای نگهداری دستور ناتمام، پیش‌نویس را انتخاب کنید.</p>
        </div>
        <form wire:submit="issue" style="display:grid;gap:1.25rem">
            {{ $this->form }}
            @if($errors->any())<div class="sm-summary" role="alert" aria-live="polite"><strong>لطفاً موارد زیر را اصلاح کنید:</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
            <section class="sm-card">
                <h3 class="sm-section-title">تأیید و صدور دستور</h3>
                <p class="sm-help">با صدور، دستور ثبت و در مسیر انتخاب‌شده قابل پیگیری می‌شود. در صورت تکمیل نبودن اطلاعات، پیش‌نویس را ذخیره کنید.</p>
                <div class="sm-actions">
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="issue,saveDraft">صدور دستور</x-filament::button>
                    <x-filament::button type="button" color="gray" wire:click="saveDraft" wire:loading.attr="disabled" wire:target="issue,saveDraft">ذخیره پیش‌نویس</x-filament::button>
                </div>
            </section>
        </form>
        @include('filament.pages.partials.secretariat-training-play',['trainingSection'=>'create'])
    </div>
        </div>
        @include('filament.pages.partials.secretariat-mobile-nav',['active'=>'create'])
    </div>
</x-filament-panels::page>
