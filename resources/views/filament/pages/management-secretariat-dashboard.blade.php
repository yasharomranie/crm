<x-filament-panels::page>
    <div class="secretariat-app" dir="rtl" data-secretariat-page="dashboard">
        @include('filament.pages.partials.secretariat-mobile-styles')
        <div class="sm-content">
    @if (! $hasMembership)
        <x-filament::section heading="راه‌اندازی دبیرخانه هوشمند مدیریت">
            <p>مجوز ورود به ماژول دارید. برای مشاهده و انجام کارهای یک سازمان، نقش دبیرخانه شما باید در همان سازمان توسط مدیر مجاز ثبت شود.</p>
            @if (\App\Filament\Pages\ManagementSecretariatSetup::canAccess())
                <x-filament::button tag="a" :href="\App\Filament\Pages\ManagementSecretariatSetup::getUrl()" class="mt-4">تنظیمات راه‌اندازی و نقش‌ها</x-filament::button>
            @endif
        </x-filament::section>
    @else
    <div dir="rtl" class="secretariat-management-ui" style="display:grid;gap:1rem" x-data
        x-on:secretariat-directive-opened.window="$nextTick(() => requestAnimationFrame(() => { const detail = document.getElementById('secretariat-directive-detail'); if (detail) { detail.focus({preventScroll:true}); detail.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'}); } }))">
        @include('filament.pages.partials.secretariat-management-styles')
        @if($employeeView)
            @include('filament.pages.partials.secretariat-employee-inbox')
        @else
        <x-filament::section>
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:1rem">
                <div>
                    <h2 style="font-size:1.25rem;font-weight:700">مرکز کنترل دستورات مدیریت</h2>
                    <p class="text-sm text-gray-500">آمار واقعی دستورات در محدوده مجاز شما</p>
                </div>
                <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
                    <label class="text-sm">سازمان
                        <select wire:model.live="companyFilter" class="rounded-md border-gray-300 dark:bg-gray-800">
                            <option value="">همه سازمان‌های مجاز</option>
                            @foreach ($this->companies() as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if (\App\Filament\Pages\ManagementDirectiveCreate::canAccess())
                        <x-filament::button tag="a" :href="\App\Filament\Pages\ManagementDirectiveCreate::getUrl()">ثبت دستور جدید</x-filament::button>
                    @endif
                </div>
            </div>
        </x-filament::section>
        <details class="sm-filter-panel" open x-data x-init="$el.open = !window.matchMedia('(max-width:767px)').matches">
            <summary>فیلتر و خروجی گزارش</summary>
            <x-filament::section>
            <form class="sm-single-column" wire:submit="applyFilters" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,170px),1fr));gap:.75rem">
                <label>بازه ثبت دستور <select wire:model="filterDraft.period" class="rounded-md dark:bg-gray-800"><option value="all">همه زمان‌ها</option><option value="today">امروز</option><option value="week">از شنبه</option><option value="month">ماه شمسی جاری</option><option value="custom">بازه دلخواه شمسی</option></select></label>
                <label>از تاریخ شمسی <input wire:model="filterDraft.from" placeholder="۱۴۰۵/۱۰/۰۱" class="rounded-md dark:bg-gray-800"></label>
                <label>تا تاریخ شمسی <input wire:model="filterDraft.to" placeholder="۱۴۰۵/۱۰/۳۰" class="rounded-md dark:bg-gray-800"></label>
                <label>واحد <select wire:model="filterDraft.department" class="rounded-md dark:bg-gray-800"><option value="">همه</option>@foreach ($this->filterChoices('department') as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>مسئول <select wire:model="filterDraft.assignee" class="rounded-md dark:bg-gray-800"><option value="">همه</option>@foreach ($this->filterChoices('assignee') as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>نوع صادرکننده <select wire:model="filterDraft.issuer_role" class="rounded-md dark:bg-gray-800"><option value="">همه</option><option value="chair">رئیس هیئت‌مدیره</option><option value="internal_manager">مدیر داخلی</option></select></label>
                <label>اولویت <select wire:model="filterDraft.priority" class="rounded-md dark:bg-gray-800"><option value="">همه</option><option value="normal">عادی</option><option value="important">مهم</option><option value="urgent">فوری</option><option value="critical">بحرانی</option></select></label>
                <label>جست‌وجوی عنوان <input wire:model="filterDraft.search" class="rounded-md dark:bg-gray-800"></label>
                <label>وضعیت <select wire:model="filterDraft.state" class="rounded-md dark:bg-gray-800"><option value="all">همه</option><option value="open">باز</option><option value="overdue">معوق</option><option value="critical">بحرانی</option><option value="review_mine">منتظر بررسی من</option>@foreach (\App\Enums\ManagementDirectiveStatus::cases() as $state)<option value="{{ $state->value }}">{{ $state->label() }}</option>@endforeach</select></label>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:end">
                    <x-filament::button type="submit">اعمال فیلتر</x-filament::button>
                    <x-filament::button tag="a" :href="route('management-secretariat.report.excel',$this->filters())" color="gray">اکسل</x-filament::button>
                    <x-filament::button tag="a" :href="route('management-secretariat.report.pdf',$this->filters())" target="_blank" color="gray">چاپ / PDF</x-filament::button>
                </div>
            </form>
            @error('from')<p class="text-danger-600">{{ $message }}</p>@enderror
            @error('to')<p class="text-danger-600">{{ $message }}</p>@enderror
        </x-filament::section>
        </details>
        @if ($selected)
            @include('filament.pages.partials.secretariat-selected-directive', ['directive' => $selected])
        @endif
        <div class="sm-kpi-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr));gap:.75rem">
            @foreach (['open'=>'فعال','new'=>'منتظر دریافت','in_progress'=>'در حال انجام','overdue'=>'معوق','critical'=>'بحرانی','review'=>'منتظر تأیید من','closed'=>'مختومه'] as $key => $label)
                <x-filament::section>
                    <button class="sm-kpi w-full text-start" type="button" aria-pressed="{{ ($this->activeFilters['state']??'all')=== (['new'=>'issued','review'=>'review_mine','in_progress'=>'in_progress','closed'=>'closed'][$key]??$key) ? 'true':'false' }}" wire:click="filterState('{{ ['new'=>'issued','review'=>'review_mine'][$key] ?? $key }}')"><span class="sm-help">{{ $label }}</span><strong style="{{ in_array($key,['overdue','critical']) ? 'color:var(--sm-danger)' : '' }}">{{ \Illuminate\Support\Number::toPersian($snapshot[$key]) }}</strong></button>
                </x-filament::section>
            @endforeach
        </div>
        <x-filament::section heading="نرخ تکمیل در موعد">
            @if ($snapshot['ontime_rate'] !== null)
                <strong style="font-size:1.75rem">{{ \Illuminate\Support\Number::format($snapshot['ontime_rate']) }}٪</strong>
                <p class="text-sm text-gray-500">{{ \Illuminate\Support\Number::format($snapshot['ontime']) }} از {{ \Illuminate\Support\Number::format($snapshot['ontime_denominator']) }} دستور مختومه دارای مهلت و تاریخ پایان، در بازه ثبت انتخاب‌شده.</p>
            @else
                <p class="text-sm text-gray-500">داده کافی برای محاسبه درصد وجود ندارد.</p>
            @endif
        </x-filament::section>
        <x-filament::section heading="کنترل کیفیت اجرا و زمان پاسخ">
            <div class="sm-kpi-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr));gap:.75rem">
                @foreach(['registered'=>'ثبت‌شده','draft'=>'پیش‌نویس','cancelled'=>'لغوشده','blocked'=>'دارای مانع','awaiting_commission'=>'منتظر کمیسیون','awaiting_review'=>'منتظر بررسی','missing_assignee'=>'باز بدون مسئول','missing_deadline'=>'باز بدون مهلت','without_report'=>'فعال بدون گزارش','returned_events'=>'دفعات برگشت'] as $key=>$label)
                    <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-3"><span class="text-sm text-gray-500">{{ $label }}</span><div style="font-size:1.35rem;font-weight:700">{{ \Illuminate\Support\Number::format($snapshot[$key]) }}</div></div>
                @endforeach
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.75rem;margin-top:1rem">
                @foreach(['completion_hours'=>'میانگین زمان انجام','delay_hours'=>'میانگین تأخیر موارد دیرکرد','review_hours'=>'میانگین زمان بررسی نهایی'] as $key=>$label)
                    <div class="rounded-lg bg-gray-100 dark:bg-gray-800 p-3"><span>{{ $label }}</span><div style="font-size:1.35rem;font-weight:700">{{ $snapshot[$key]['hours']===null?'—':\Illuminate\Support\Number::format($snapshot[$key]['hours']).' ساعت' }}</div><small>بر اساس {{ $snapshot[$key]['n'] }} دستور با زمان معتبر</small></div>
                @endforeach
            </div>
        </x-filament::section>
        <x-filament::section heading="روند هفت روز اخیر">
            <p class="text-sm text-gray-500">شمار دستورهای ثبت و مختومه در محدوده فیلتر انتخابی. دو شاخص مستقل هستند و الزاماً به دستورهای یکسان اشاره نمی‌کنند.</p>
            @php($maxTrend=max(1,collect($snapshot['trend'])->flatMap(fn($item)=>[$item['registered'],$item['closed']])->max()))
            <div style="display:grid;gap:.6rem;margin-top:1rem">
                @foreach($snapshot['trend'] as $day)
                    <div style="display:grid;grid-template-columns:70px 1fr;gap:.5rem;align-items:center">
                        <bdi>{{ $day['day'] }}</bdi><div style="display:grid;gap:.25rem">
                            <div style="display:flex;align-items:center;gap:.5rem"><span style="display:inline-block;width:{{ 100*$day['registered']/$maxTrend }}%;max-width:85%;height:8px;background:#6366f1;border-radius:4px"></span><small>{{ $day['registered'] }} ثبت</small></div>
                            <div style="display:flex;align-items:center;gap:.5rem"><span style="display:inline-block;width:{{ 100*$day['closed']/$maxTrend }}%;max-width:85%;height:8px;background:#0891b2;border-radius:4px"></span><small>{{ $day['closed'] }} اتمام</small></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
        <x-filament::section heading="آخرین موانع مستند">
            <p class="text-sm text-gray-500">فقط علت‌هایی که کاربران ثبت کرده‌اند؛ استنباط یا مقصرسازی خودکار انجام نمی‌شود.</p>
            @forelse($snapshot['latest_blockers'] as $event)
                <div style="border-top:1px solid #8883;padding-block:.5rem"><strong>{{ $event->directive?->title }}</strong> · {{ $event->occurred_at?->toJalali() }}<p>{{ $event->note }}</p></div>
            @empty<p class="text-sm text-gray-500">مانع مستندی در محدوده گزارش وجود ندارد.</p>@endforelse
        </x-filament::section>
        @if ($mySubtasks->isNotEmpty())
            <x-filament::section heading="زیرکارهای ارجاع‌شده به من">
                @foreach ($mySubtasks as $subtask)
                    <div wire:key="my-subtask-{{ $subtask->id }}" style="padding:.75rem;border-bottom:1px solid #ddd">
                        <strong>{{ $subtask->title }}</strong> · {{ $subtask->due_at?->toJalali() ?? '—' }}
                        @if ($subtask->completed_at)<span>انجام شده</span>@else
                            <input wire:model="subtaskNotes.{{ $subtask->id }}" class="rounded-md dark:bg-gray-800" placeholder="نتیجه انجام">
                            <x-filament::button wire:click="completeWorkItem({{ $subtask->id }})">ثبت نتیجه</x-filament::button>
                        @endif
                    </div>
                @endforeach
            </x-filament::section>
        @endif
        <x-filament::section heading="موارد معوق">
            <div class="sm-table-wrap" style="overflow:auto">
                <table role="table" class="sm-responsive-table" style="width:100%;text-align:right;white-space:nowrap;line-height:2.5">
                    <thead><tr role="row">@foreach (['دستور','واحد','مسئول','مهلت','وضعیت'] as $heading)<th role="columnheader" scope="col" style="padding-inline:.5rem">{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>
                    @forelse ($snapshot['overdue_rows'] as $directive)
                        <tr role="row" class="border-t border-gray-200 dark:border-gray-700">
                            <td data-label="دستور" role="cell" style="padding:.5rem;white-space:normal"><button type="button" class="text-primary-600 font-medium" wire:click="openDirective('{{ $directive->public_id }}')">{{ $directive->title }}</button></td>
                            <td data-label="واحد" role="cell">{{ $directive->department?->name ?? '—' }}</td>
                            <td data-label="مسئول" role="cell">{{ $directive->assignee?->name ?? '—' }}</td>
                            <td data-label="مهلت" role="cell" dir="ltr">{{ $directive->due_at?->toJalali() }}</td>
                            <td data-label="وضعیت" role="cell">{{ $directive->status->label() }}</td>
                        </tr>
                    @empty <tr role="row"><td colspan="5" class="text-gray-500">دستور معوقی در محدوده مجاز شما یافت نشد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:1rem">
            @foreach (['by_department'=>['عملکرد واحدها','department'],'by_assignee'=>['حجم کار مسئولان','assignee']] as $key => [$title,$relation])
                <x-filament::section :heading="$title">
                    <div class="sm-table-wrap" style="overflow:auto">
                        <table role="table" class="sm-responsive-table" style="width:100%;text-align:right;line-height:2.5">
                            <thead><tr role="row"><th role="columnheader" scope="col">نام</th><th role="columnheader" scope="col">باز</th><th role="columnheader" scope="col">معوق</th><th role="columnheader" scope="col">مختومه</th><th role="columnheader" scope="col">به‌موقع</th></tr></thead>
                            <tbody>
                            @forelse ($snapshot[$key] as $entry)
                                <tr role="row" class="border-t border-gray-200 dark:border-gray-700"><td data-label="نام" role="cell">@if ($entry->{$relation})<button type="button" class="text-primary-600" wire:click="drilldown('{{ $relation }}',{{ $entry->{$relation}->id }})">{{ $entry->{$relation}->name }}</button>@else تعیین نشده @endif</td><td data-label="باز" role="cell">{{ \Illuminate\Support\Number::format((int) $entry->open_count) }}</td><td data-label="معوق" role="cell">{{ \Illuminate\Support\Number::format((int) $entry->overdue_count) }}</td><td data-label="مختومه" role="cell">{{ \Illuminate\Support\Number::format((int) $entry->closed_count) }}</td><td data-label="به‌موقع" role="cell">{{ $entry->eligible_count ? \Illuminate\Support\Number::format(round(100*$entry->ontime_count/$entry->eligible_count,1)).'٪' : '—' }}</td></tr>
                            @empty <tr role="row"><td colspan="3" class="text-gray-500">داده‌ای ثبت نشده است.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @endforeach
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:1rem">
            <x-filament::section heading="وضعیت کمیسیون‌ها">
                <div class="sm-table-wrap" style="overflow:auto"><table role="table" class="sm-responsive-table" style="width:100%;text-align:right;line-height:2.5">
                    <thead><tr role="row"><th role="columnheader" scope="col">کمیسیون</th><th role="columnheader" scope="col">صف</th><th role="columnheader" scope="col">پیوست جلسه</th><th role="columnheader" scope="col">سوابق نهایی</th></tr></thead>
                    <tbody>@forelse ($snapshot['commissions'] as $entry)<tr role="row"><td data-label="کمیسیون" role="cell">{{ $entry->commission?->name }}</td><td data-label="صف" role="cell">{{ \Illuminate\Support\Number::format((int)$entry->queued_count) }}</td><td data-label="پیوست جلسه" role="cell">{{ \Illuminate\Support\Number::format((int)$entry->attached_count) }}</td><td data-label="سوابق نهایی" role="cell">{{ \Illuminate\Support\Number::format((int)$entry->final_count) }}</td></tr>@empty<tr role="row"><td colspan="4" class="text-gray-500">سابقه ارجاع مجاز وجود ندارد.</td></tr>@endforelse</tbody>
                </table></div>
            </x-filament::section>
            <x-filament::section heading="مهلت‌های هفت روز آینده">
                @forelse ($snapshot['upcoming'] as $r)<p style="padding:.5rem;border-bottom:1px solid #ddd">{{ $r->due_at?->toJalali() }} · <button class="text-primary-600" wire:click="openDirective('{{ $r->public_id }}')">{{ $r->title }}</button> · {{ $r->assignee?->name ?? '—' }}</p>@empty<p class="text-gray-500">دستور نزدیک مهلت وجود ندارد.</p>@endforelse
            </x-filament::section>
        </div>
        <x-filament::section heading="دستورهای مطابق فیلتر">
            <p class="text-sm text-gray-500">تعداد کل: {{ \Illuminate\Support\Number::format($snapshot['matching']) }} · صفحه {{ \Illuminate\Support\Number::format($this->resultPage) }} · حداکثر ۵۰ ردیف در هر صفحه</p>
            <div class="sm-table-wrap" style="overflow:auto">
                <table role="table" class="sm-responsive-table" style="width:100%;text-align:right;line-height:2.5">
                    <thead><tr role="row"><th role="columnheader" scope="col">دستور</th><th role="columnheader" scope="col">مسئول</th><th role="columnheader" scope="col">وضعیت</th></tr></thead>
                    <tbody>
                    @forelse ($snapshot['recent'] as $directive)
                        <tr role="row" class="border-t border-gray-200 dark:border-gray-700"><td data-label="دستور" role="cell"><button type="button" class="text-primary-600 font-medium" wire:click="openDirective('{{ $directive->public_id }}')">{{ $directive->title }}</button></td><td data-label="مسئول" role="cell">{{ $directive->assignee?->name ?? '—' }}</td><td data-label="وضعیت" role="cell">{{ $directive->status->label() }}</td></tr>
                    @empty <tr role="row"><td colspan="3" class="text-gray-500">دستوری در محدوده دسترسی شما وجود ندارد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div style="display:flex;gap:.5rem;margin-top:.75rem">
                @if ($this->resultPage>1)<x-filament::button wire:click="previousResults" color="gray">صفحه قبل</x-filament::button>@endif
                @if ($this->resultPage*50<$snapshot['matching'])<x-filament::button wire:click="nextResults" color="gray">صفحه بعد</x-filament::button>@endif
            </div>
        </x-filament::section>
        @endif
    </div>
    @include('filament.pages.partials.secretariat-training-play',['trainingSection'=>'dashboard'])
    @endif
        </div>
        @include('filament.pages.partials.secretariat-mobile-nav',['active'=>'dashboard'])
    </div>
</x-filament-panels::page>
