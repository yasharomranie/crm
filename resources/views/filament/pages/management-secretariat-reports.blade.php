<x-filament-panels::page>
    <div class="secretariat-app" dir="rtl" data-secretariat-page="reports">
        @include('filament.pages.partials.secretariat-mobile-styles')
        <div class="sm-content">
    <div dir="rtl" class="secretariat-management-ui">
        @include('filament.pages.partials.secretariat-management-styles')
        <nav class="sm-section-jumps" aria-label="بخش‌های این صفحه"><a href="#sm-section-personal">برنامه گزارش</a><a href="#sm-section-proposals">پیشنهادها</a><a href="#sm-section-bale">بله</a><a href="#sm-section-sms">پیامک</a><a href="#sm-section-history">سوابق</a></nav>
        <x-filament::section id="sm-section-personal" heading="برنامه گزارش شخصی">
            <p class="text-sm text-gray-500">برنامه فقط برای حساب خودتان است. گزارش در زمان تهران و با دسترسی معتبر همان زمان تولید می‌شود. اعلان داخل پنل ثبت می‌شود. ارسال گزارش در بله تنها با اتصال شخصی، رضایت جداگانه و گزینه خود برنامه انجام می‌شود.</p>
            <form class="sm-single-column" wire:submit="save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:1rem;margin-top:1rem">
                <label>سازمان <span class="sm-required">الزامی</span> <select wire:model.live="company" @disabled($editing) class="rounded-md dark:bg-gray-800"><option value="">انتخاب</option>@foreach($companies as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>نام گزارش <span class="sm-required">الزامی</span> <input wire:model="form.name" maxlength="100" class="rounded-md dark:bg-gray-800" placeholder="گزارش صبحگاهی مدیر"></label>
                <label>نوع گزارش <span class="sm-required">الزامی</span> <select wire:model="form.focus" class="rounded-md dark:bg-gray-800">@foreach($focuses as $id=>$label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
                <label>واحد <select wire:model="form.department_id" class="rounded-md dark:bg-gray-800"><option value="">همه مجاز</option>@foreach($choices['department'] as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>مسئول <select wire:model="form.assignee_id" class="rounded-md dark:bg-gray-800"><option value="">همه مجاز</option>@foreach($choices['assignee'] as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>بازه داده <select wire:model="form.period" class="rounded-md dark:bg-gray-800"><option value="all">همه دستورها</option><option value="today">امروز</option><option value="week">این هفته</option><option value="month">این ماه</option></select></label>
                <label>تناوب <span class="sm-required">الزامی</span> <select wire:model.live="form.frequency" class="rounded-md dark:bg-gray-800"><option value="daily">روزانه</option><option value="weekly">هفتگی</option><option value="monthly">ماهانه شمسی</option></select></label>
                @if($form['frequency']==='weekly')<label>روز هفته <span class="sm-required">الزامی</span> <select wire:model="form.day_of_week" class="rounded-md dark:bg-gray-800">@foreach([6=>'شنبه',0=>'یکشنبه',1=>'دوشنبه',2=>'سه‌شنبه',3=>'چهارشنبه',4=>'پنجشنبه',5=>'جمعه'] as $id=>$label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>@endif
                @if($form['frequency']==='monthly')<label>روز ماه شمسی <span class="sm-required">الزامی</span> <input type="number" min="1" max="28" wire:model="form.jalali_day" class="rounded-md dark:bg-gray-800"></label>@endif
                <label>ساعت <span class="sm-required">الزامی</span> <input type="time" wire:model="form.time" class="rounded-md dark:bg-gray-800"></label>
                <label><input type="checkbox" wire:model="form.is_active"> برنامه فعال باشد</label>
                <label><input type="checkbox" wire:model="form.bale_enabled"> ارسال خلاصه آماری در بازوی بله</label>
                <label><input type="checkbox" wire:model="form.include_ai"> تحلیل آماری اختیاری AI (با سقف مصرف سازمان)</label>
                <div>@foreach($errors->all() as $error)<p class="text-danger-600">{{ $error }}</p>@endforeach
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save">ذخیره برنامه گزارش</x-filament::button>
                    @if($editing)<x-filament::button color="gray" type="button" wire:click="clearForm">انصراف</x-filament::button>@endif
                </div>
            </form>
            @if(!$editing && count($recipients))
                <div style="margin-top:1rem;display:grid;gap:.5rem">
                    <p class="text-sm text-gray-500">پیشنهاد همین برنامه به مدیر دیگر فقط در کارتابل او ثبت می‌شود. هیچ فیلتر خصوصی یا رضایت ارسال پیام‌رسان/تحلیل AI منتقل نمی‌شود.</p>
                    <label>گیرنده پیشنهاد <select wire:model="recipient" class="rounded-md dark:bg-gray-800"><option value="">انتخاب مدیر</option>@foreach($recipients as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                    <x-filament::button type="button" color="gray" wire:click="propose" wire:confirm="پیشنهاد برنامه داخلی برای این مدیر ثبت شود؟">پیشنهاد به مدیر</x-filament::button>
                </div>
            @endif
        </x-filament::section>
        <x-filament::section id="sm-section-proposals" heading="پیشنهادهای گزارش مدیریتی">
            @forelse($proposals as $proposal)
                <div style="padding-block:.75rem;border-bottom:1px solid #8883">
                    <strong>{{ $proposal->payload['name'] }}</strong> · {{ $proposal->company->name }} · {{ $proposal->proposer->name }}
                    <p>{{ $focuses[$proposal->payload['focus']] }} · {{ ['daily'=>'روزانه','weekly'=>'هفتگی','monthly'=>'ماهانه شمسی'][$proposal->payload['frequency']] }} · {{ $proposal->payload['time'] }}</p>
                    <x-filament::button size="sm" wire:click="resolveProposal({{ $proposal->id }},true)" wire:confirm="برنامه داخلی شخصی با همین تناوب فعال شود؟ ارسال بله و تحلیل AI خاموش می‌مانند.">پذیرش و فعال‌سازی</x-filament::button>
                    <x-filament::button size="sm" color="gray" wire:click="resolveProposal({{ $proposal->id }},false)">رد پیشنهاد</x-filament::button>
                </div>
            @empty<p class="text-sm text-gray-500">پیشنهاد در انتظار پاسخ ندارید.</p>@endforelse
            @if($sentProposals->isNotEmpty())<h3 class="font-semibold">پیشنهادهای اخیر ارسال‌شده</h3>@foreach($sentProposals as $proposal)<p class="text-sm">{{ $proposal->payload['name'] }} · {{ $proposal->recipient->name }} · {{ $proposal->company->name }} · {{ $proposal->state==='pending' && $proposal->expires_at->isPast()?'منقضی':(['pending'=>'در انتظار','accepted'=>'پذیرفته','declined'=>'رد شده'][$proposal->state]??'—') }}</p>@endforeach @endif
        </x-filament::section>
        <x-filament::section id="sm-section-bale" heading="اتصال حساب شخصی به بازوی بله">
            <p class="text-sm text-gray-500">کد یک‌بارمصرف ۱۰ دقیقه اعتبار دارد. آن را فقط به بازوی اختصاصی سازمان در گفتگوی خصوصی ارسال کنید. سپس در همین صفحه اتصال را تأیید کنید. کد را برای هیچ فرد دیگری نفرستید.</p>
            @foreach($companies as $id=>$name)
                @if(in_array((int)$id,$baleCompanies))
                    @php($link=$baleLinks->get($id))
                    <div style="padding-block:.75rem">{{ $name }}: {{ $link?->confirmed_at ? 'متصل' : 'وصل نشده' }}
                        <x-filament::button size="sm" wire:click="requestBaleCode({{ $id }})" wire:confirm="صدور کد تازه اتصال قبلی را لغو می‌کند.">ساخت کد اتصال</x-filament::button>
                        @if($link?->chat_id && !$link->confirmed_at && $link->expires_at?->isFuture())
                            <span>شناسه گفتگو: ‌<bdi>{{ substr($link->chat_id,-4) }}</bdi> (چهار رقم آخر)</span>
                            <x-filament::button size="sm" wire:click="confirmBale({{ $id }},true)" wire:confirm="فقط اگر اتصال را خودتان ایجاد کرده‌اید تأیید کنید.">تأیید اتصال</x-filament::button>
                        @endif
                        @if($link?->confirmed_at)
                            <span>گزارش دوره‌ای: {{ $link->reports_enabled ? 'فعال' : 'خاموش' }}</span>
                            <x-filament::button size="sm" wire:click="baleReportsConsent({{ $id }},true)" wire:confirm="رضایت ارسال آمار گزارش‌های فعال به گفتگوی خصوصی خود را می‌دهید؟">فعال‌سازی گزارش در بله</x-filament::button>
                            <x-filament::button size="sm" color="gray" wire:click="baleReportsConsent({{ $id }},false)">لغو رضایت گزارش</x-filament::button>
                            <span>جزئیات غیرمحرمانه: {{ $link->details_consent ? 'مجاز' : 'خاموش' }}</span>
                            @if(in_array((int)$id,$baleDetailCompanies))<x-filament::button size="sm" color="gray" wire:click="baleDetailsConsent({{ $id }},true)" wire:confirm="در صورت اجازه سازمان، عنوان و نتیجه غیرمحرمانه در بازوی بله نمایش داده می‌شود.">رضایت جزئیات دستور</x-filament::button>@else<span class="text-sm text-gray-500">سازمان نمایش جزئیات را فعال نکرده است.</span>@endif
                            <x-filament::button size="sm" color="gray" wire:click="baleDetailsConsent({{ $id }},false)">لغو رضایت جزئیات</x-filament::button>
                        @endif
                        @if($link)<x-filament::button size="sm" color="gray" wire:click="confirmBale({{ $id }},false)">لغو اتصال</x-filament::button>@endif
                        @if($baleCompany===$id && $baleCode)<p dir="ltr" style="user-select:all;word-break:break-all"><code>/link {{ $baleCode }}</code></p><p class="text-sm">این پیام را در گفتگوی خصوصی بازو ارسال کنید و صفحه را پس از دریافت پاسخ تازه کنید.</p>@endif
                    </div>
                @endif
            @endforeach
        </x-filament::section>
        <x-filament::section id="sm-section-sms" heading="رضایت دریافت پیامک">
            <p class="text-sm text-gray-500">پیامک حاوی اطلاعات محرمانه نیست؛ فقط یادآوری بررسی کارتابل است. شماره ثبت‌شده باید از قبل تأیید شده باشد.</p>
            @foreach($companies as $id=>$name)
                <div style="padding-block:.5rem">{{ $name }}: {{ $preferences->get($id)?->consented_at ? 'رضایت ثبت شده' : 'خاموش' }}
                    <x-filament::button size="sm" wire:click="smsConsent({{ $id }},true)" wire:confirm="رضایت دریافت پیامک یادآوری را ثبت می‌کنید؟">فعال کردن</x-filament::button>
                    <x-filament::button size="sm" color="gray" wire:click="smsConsent({{ $id }},false)">لغو رضایت</x-filament::button>
                </div>
            @endforeach
        </x-filament::section>
        <x-filament::section id="sm-section-history" heading="برنامه‌ها و تاریخچه اجرا">
            @forelse($schedules as $schedule)
                <div style="border-bottom:1px solid #8883;padding-block:1rem">
                    <strong>{{ $schedule->name }}</strong> · {{ $schedule->company->name }} · {{ $schedule->time }} · {{ $schedule->is_active ? 'فعال' : 'غیرفعال' }}
                    <x-filament::button color="gray" size="sm" wire:click="edit({{ $schedule->id }})">ویرایش</x-filament::button>
                    @foreach($schedule->runs as $run)<p class="text-sm text-gray-500">{{ \Morilog\Jalali\Jalalian::fromCarbon($run->slot_date)->format('Y/m/d') }}: {{ $run->status==='generated'?'گزارش تولید شد':'دسترسی نامعتبر؛ ارسال نشد' }} @if($run->baleDelivery) · بله: {{ ['pending'=>'در صف','sending'=>'در حال تلاش','accepted'=>'پذیرفته‌شده توسط بازو','uncertain'=>'نامشخص؛ ارسال دوباره خودکار نیست','skipped'=>'ارسال نشد'][$run->baleDelivery->state] ?? '—' }} @endif @if($run->analysis) · تحلیل: {{ ['pending'=>'در صف','processing'=>'در حال تحلیل','completed'=>'آماده','local'=>'فقط گزارش محلی','skipped'=>'اجرا نشد','uncertain'=>'نامشخص'][$run->analysis->state]??'—' }} @endif</p>
                    @if($run->status==='generated' && ($scopeHashes[$schedule->id]??null) && hash_equals($scopeHashes[$schedule->id],(string)$run->scope_hash) && isset($run->metrics['agent_queued']))
                        <details class="text-sm"><summary>عملیات خودکار دبیر در زمان گزارش</summary>
                        <p>ثبت‌شده: {{ $run->metrics['agent_queued'] }} · پذیرفته‌شده: {{ $run->metrics['agent_accepted'] }} · تلاش پوش: {{ $run->metrics['agent_attempted'] }} · در انتظار: {{ $run->metrics['agent_pending'] }} · نامطمئن: {{ $run->metrics['agent_uncertain'] }} · رد یا متوقف: {{ $run->metrics['agent_skipped'] }} · ناموفق: {{ $run->metrics['agent_failed']??0 }}</p></details>
                    @endif
                    @if($run->analysis?->state==='completed' && $run->analysis->scope_role===($roles[$schedule->company_id]??null) && $run->analysis->suggestion)<details class="text-sm"><summary>پیشنهاد مدل در زمان گزارش</summary><p style="white-space:pre-wrap">{{ $run->analysis->suggestion }}</p></details>@endif
                    @endforeach
                </div>
            @empty<p>هنوز برنامه‌ای تعریف نشده است.</p>@endforelse
            <a href="{{ \App\Filament\Pages\ManagementSecretariatAssistant::getUrl() }}" class="text-primary-600">مشاهده گزارش به‌روز در دبیر هوشمند</a>
        </x-filament::section>
    </div>
    @include('filament.pages.partials.secretariat-training-play',['trainingSection'=>'reports'])
        </div>
        @include('filament.pages.partials.secretariat-mobile-nav',['active'=>'reports'])
    </div>
</x-filament-panels::page>
