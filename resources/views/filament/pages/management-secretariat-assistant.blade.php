<x-filament-panels::page>
    <div dir="rtl" class="secretariat-management-ui">
        @include('filament.pages.partials.secretariat-management-styles')
        <x-filament::section heading="گزارش تخصصی و پیگیری دستورها">
            <p class="text-sm text-gray-500">سؤال خود را مطرح کنید؛ پاسخ قطعی از دستورهای قابل مشاهده شما تهیه می‌شود. تمرکزهای قابل تشخیص: معوق، بحرانی، مانع، منتظر تأیید، کمیسیون، بسته و هفته آینده. تحلیل هوشمند اختیاری و فقط آماری است.</p>
            <div class="sm-card"><h3 class="sm-section-title">از دبیر هوشمند بپرسید</h3><div class="sm-actions">
                <x-filament::button type="button" color="gray" wire:click="$set('question','چه کارهایی عقب افتاده‌اند؟')">دستورهای معوق</x-filament::button>
                <x-filament::button type="button" color="gray" wire:click="$set('question','چه دستورهایی بدون گزارش مانده‌اند؟')">بدون گزارش</x-filament::button>
                <x-filament::button type="button" color="gray" wire:click="$set('question','چه کارهایی منتظر تأیید من است؟')">منتظر تأیید من</x-filament::button>
                <x-filament::button type="button" color="gray" wire:click="$set('question','کدام دستورها بحرانی هستند؟')">کارهای بحرانی</x-filament::button>
            </div><p class="sm-help">یکی از پرسش‌های آماده را انتخاب کنید یا پرسش خود را بنویسید. تا پیش از دریافت گزارش، اقدامی انجام نمی‌شود.</p></div>
            <form wire:submit="ask" class="sm-form-grid" style="margin-top:1rem">
                <label>سازمان <span class="sm-required">الزامی</span> <select wire:model.live="company" class="rounded-md dark:bg-gray-800"><option value="">انتخاب کنید</option>@foreach($companies as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>واحد <select wire:model="department" class="rounded-md dark:bg-gray-800"><option value="">همه واحدهای مجاز</option>@foreach($choices['department'] as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>مسئول <select wire:model="assignee" class="rounded-md dark:bg-gray-800"><option value="">همه مسئولان مجاز</option>@foreach($choices['assignee'] as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>بازه ثبت دستور <select wire:model="period" class="rounded-md dark:bg-gray-800"><option value="all">همه</option><option value="today">امروز</option><option value="week">این هفته</option><option value="month">این ماه</option></select></label>
                <label class="sm-full">پرسش <span class="sm-required">الزامی</span> <textarea wire:model="question" maxlength="500" rows="3" placeholder="چه کارهایی عقب افتاده؟" class="w-full rounded-md dark:bg-gray-800"></textarea></label>
                <label class="sm-full"><input type="checkbox" wire:model="analyzeWithAi"> پیشنهاد تکمیلی هوش مصنوعی (فقط اعداد، بدون نام و متن)</label>
                @foreach($errors->all() as $error)<p class="text-danger-600">{{ $error }}</p>@endforeach
                <div class="sm-full sm-actions"><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="ask">دریافت گزارش</x-filament::button><span class="sm-help" wire:loading wire:target="ask">در حال تهیه گزارش از داده‌های مجاز…</span></div>
            </form>
        </x-filament::section>
        @if($result)
            <x-filament::section heading="گزارش مستند و قابل پیگیری">
                <p>{{ $result['summary'] }}</p>
                <p class="text-sm text-gray-500">محدوده: {{ $result['scopeNote'] }}</p>
                @foreach($result['scopeWarnings'] as $warning)<p class="text-warning-600">{{ $warning }}</p>@endforeach
                @if($result['focus']==='commission')<div>@foreach($result['snapshot']['commissions'] as $entry)<p>{{ $entry->commission?->name }}: {{ $entry->queued_count }} در صف، {{ $entry->attached_count }} در فرم جلسه، {{ $entry->final_count }} نهایی</p>@endforeach</div>@endif
                <p class="text-sm text-gray-500">دارای مانع: {{ $result['metrics']['blocked'] }} | در صف کمیسیون: {{ $result['metrics']['agenda_queued'] }} | ثبت در جلسه: {{ $result['metrics']['agenda_attached'] }}</p>
                <div style="overflow:auto;margin-top:1rem">
                    <table style="width:100%;text-align:right;line-height:2.5"><thead><tr><th>دستور</th><th>مسئول</th><th>وضعیت</th><th>موعد</th><th>شناسه پیگیری</th></tr></thead><tbody>
                        @forelse($result['rows'] as $row)<tr><td>{{ $row->title }}</td><td>{{ $row->assignee?->name ?? '—' }}</td><td>{{ $row->status->label() }}</td><td>{{ $row->due_at ? \Morilog\Jalali\Jalalian::fromCarbon($row->due_at)->format('Y/m/d') : '—' }}</td><td><small>{{ $row->public_id }}</small></td></tr>@empty<tr><td colspan="5">دستور منطبق موجود نیست.</td></tr>@endforelse
                    </tbody></table>
                </div>
            </x-filament::section>
            @if($suggestion)
                <x-filament::section heading="پیشنهاد تکمیلی مدل؛ نیازمند قضاوت مدیر"><p style="white-space:pre-wrap">{{ $suggestion }}</p></x-filament::section>
            @endif
        @endif
    </div>
    @include('filament.pages.partials.secretariat-training-play',['trainingSection'=>'assistant'])
</x-filament-panels::page>
