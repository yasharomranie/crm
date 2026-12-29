<x-filament-panels::page>
    <div class="secretariat-app" dir="rtl" data-secretariat-page="setup">
        @include('filament.pages.partials.secretariat-mobile-styles')
        <div class="sm-content">
    <div dir="rtl" class="secretariat-management-ui">
        @include('filament.pages.partials.secretariat-management-styles')
        <nav class="sm-section-jumps" aria-label="بخش‌های این صفحه"><a href="#sm-section-roles">عضویت</a><a href="#sm-section-bulk">ثبت گروهی</a><a href="#sm-section-commission">کمیسیون</a><a href="#sm-section-secretary">دبیر کمیسیون</a><a href="#sm-section-notify">پیگیری</a><a href="#sm-section-sms">پیامک</a><a href="#sm-section-bale">بله</a><a href="#sm-section-delivery">گزارش ارسال</a><a href="#sm-section-ai">هوش مصنوعی</a></nav>
        <x-filament::section id="sm-section-roles" heading="راه‌اندازی و مجوزهای سازمانی">
            <div class="sm-card"><h2 class="sm-intro">راه‌اندازی گام‌به‌گام</h2><p class="sm-help">ابتدا سازمان را انتخاب کنید؛ سپس نقش‌ها، کمیسیون‌ها، اطلاع‌رسانی، بله و تحلیل هوشمند را در بخش‌های مربوط ذخیره کنید.</p></div><p class="text-sm text-gray-500">کاربران باید مجوز صفحه در نقش CRM و عضویت اختصاصی سازمانی داشته باشند. هیچ مجوز مدیریتی به‌صورت خودکار ایجاد نمی‌شود.</p>
            <div class="sm-single-column" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:.75rem;margin-top:1rem">
                <label>سازمان <span class="sm-required">برای این اقدام الزامی</span> <select wire:model.live="company" class="rounded-md dark:bg-gray-800"><option value="">انتخاب سازمان</option>@foreach ($companies as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>کاربر <span class="sm-required">برای این اقدام الزامی</span> <select wire:model="target" class="rounded-md dark:bg-gray-800"><option value="">انتخاب کاربر</option>@foreach ($users as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>نقش دبیرخانه <span class="sm-required">برای این اقدام الزامی</span> <select wire:model="role" class="rounded-md dark:bg-gray-800"><option value="chair">رئیس هیئت‌مدیره</option><option value="internal_manager">مدیر داخلی</option><option value="executor">مسئول اجرا</option><option value="commission_secretary">دبیر کمیسیون</option></select></label>
                <label><input type="checkbox" wire:model="enabled"> فعال / غیر فعال</label>
            </div>
            <x-filament::button wire:click="saveGrant" wire:confirm="تغییر عضویت اختصاصی ثبت و ممیزی می‌شود. مطمئن هستید؟">ثبت عضویت</x-filament::button>
            <div class="sm-table-wrap" style="overflow:auto;margin-top:1rem">
                <table role="table" class="sm-responsive-table" style="width:100%;text-align:right;line-height:2.4"><thead><tr role="row"><th role="columnheader" scope="col">سازمان</th><th role="columnheader" scope="col">کاربر</th><th role="columnheader" scope="col">نقش</th><th role="columnheader" scope="col">فعال</th></tr></thead><tbody>
                    @foreach($members as $member)<tr role="row"><td data-label="سازمان" role="cell">{{ $member->company->name }}</td><td data-label="کاربر" role="cell">{{ $member->user->name }}</td><td data-label="نقش" role="cell">{{ ['chair'=>'رئیس هیئت‌مدیره','internal_manager'=>'مدیر داخلی','executor'=>'مسئول اجرا','commission_secretary'=>'دبیر کمیسیون'][$member->role->value] }}</td><td data-label="فعال" role="cell">{{ $member->is_active ? 'بله' : 'خیر' }}</td></tr>@endforeach
                </tbody></table>
            </div>
        </x-filament::section>
        <x-filament::section id="sm-section-bulk" heading="ثبت گروهی مسئولان اجرا">
            <p class="text-sm text-gray-500">کارکنان فعال سازمان انتخاب‌شده که از قبل مجوز داشبورد دبیرخانه دارند و هیچ عضویت دبیرخانه‌ای ندارند. نقش‌های موجود، حساب‌های فنی و عضویت‌های غیرفعال تغییر نمی‌کنند.</p>
            @if (! $this->company)
                <p class="mt-3">ابتدا از بخش بالا سازمان را انتخاب کنید.</p>
            @else
                <label class="block mt-3"><input type="checkbox" wire:model.live="includeUnassigned"> نمایش کارکنان فاقد دپارتمان (فقط اگر متعلق به همین سازمان هستند)</label>
                @if($this->includeUnassigned)<p class="text-sm text-warning-600">انتخاب شما عضویت دبیرخانه را فقط در سازمان انتخاب‌شده ایجاد می‌کند؛ پیش از ثبت، تعلق افراد فاقد دپارتمان به همین سازمان را بررسی کنید. افراد فاقد دپارتمان که قبلاً در دبیرخانه سازمان دیگری عضو شده‌اند نمایش داده نمی‌شوند.</p>@endif
            @if ($executorCandidates->isEmpty())
                <p class="mt-3">کارمند واجد شرایط دیگری یافت نشد. مجوز داشبورد را در نقش کاربر بررسی کنید. اگر کارکنان فاقد دپارتمان هستند، گزینه بالا را فعال کنید. برای عضویت غیرفعال از ثبت تکی استفاده کنید.</p>
            @else
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-block:1rem">
                    <x-filament::button wire:click="selectAllExecutors" color="gray">انتخاب همه این فهرست ({{ $executorCandidates->count() }})</x-filament::button>
                    <x-filament::button wire:click="$set('executorTargets', [])" color="gray">لغو انتخاب</x-filament::button>
                </div>
                <div class="sm-single-column" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:.5rem;max-height:24rem;overflow:auto">
                    @foreach($executorCandidates as $candidate)
                        <label wire:key="executor-{{ $candidate->id }}"><input type="checkbox" value="{{ $candidate->id }}" wire:model="executorTargets"> {{ $candidate->name }} <span class="text-xs text-gray-500">({{ $candidate->department?->name ?? "فاقد دپارتمان؛ نیازمند تأیید تعلق سازمانی" }})</span></label>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500 mt-2">حداکثر ۲۰۰ نفر در هر مرحله. پس از ثبت، فهرست کارکنان باقی‌مانده نمایش داده می‌شود.</p>
                <x-filament::button class="mt-4" wire:click="saveExecutors" wire:confirm="تأیید می‌کنید همه افراد انتخاب‌شده متعلق به این سازمان هستند و صرفاً به عنوان مسئول اجرا ثبت شوند؟">ثبت گروهی مسئولان انتخاب‌شده</x-filament::button>
                @error('executorTargets')<p class="text-danger-600">{{ $message }}</p>@enderror
            @endif
            @endif
        </x-filament::section>
        <x-filament::section id="sm-section-commission" heading="نگاشت فرم کمیسیون">
            <label>فرم موجود <span class="sm-required">برای این اقدام الزامی</span> <select wire:model="templateId" class="rounded-md dark:bg-gray-800"><option value="">انتخاب فرم</option>@foreach ($templates as $id=>$title)<option value="{{ $id }}">{{ $title }}</option>@endforeach</select></label>
            <label>نام کمیسیون <span class="sm-required">برای این اقدام الزامی</span> <input wire:model="commissionName" class="rounded-md dark:bg-gray-800"></label>
            <x-filament::button wire:click="saveCommission" wire:confirm="این نگاشت جدول مستقل دستورهای مدیریتی را فعال می‌کند.">ثبت نگاشت</x-filament::button>
        </x-filament::section>
        <x-filament::section id="sm-section-secretary" heading="مسئول دبیرخانه کمیسیون">
            <p class="text-sm text-gray-500">پس از ثبت عضویت دبیر، کاربر و وضعیت را از بخش بالا مشخص کنید.</p>
            <label>کمیسیون <span class="sm-required">برای این اقدام الزامی</span> <select wire:model="commissionId" class="rounded-md dark:bg-gray-800"><option value="">انتخاب کمیسیون</option>@foreach($commissions as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
            <x-filament::button wire:click="saveSecretary" wire:confirm="تغییر دسترسی دبیر به این کمیسیون ثبت خواهد شد.">ثبت دسترسی دبیر</x-filament::button>
        </x-filament::section>
        <x-filament::section id="sm-section-notify" heading="سیاست اطلاع‌رسانی و پیگیری">
            <p class="text-sm text-gray-500">ابتدا از بالای صفحه سازمان را انتخاب کنید. ارسال پیش‌فرض خاموش است؛ فعال‌سازی فقط پس از تست.</p>
            <div class="sm-single-column" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:.75rem">
                <label><input type="checkbox" wire:model="reminders.is_enabled"> فعال‌سازی پیگیری خودکار</label>
                <label><input type="checkbox" wire:model="reminders.database_enabled"> اعلان داخلی</label>
                <label><input type="checkbox" wire:model="reminders.push_enabled"> پوش دستگاه‌های ثبت‌شده</label>
                <label><input type="checkbox" wire:model="reminders.sms_enabled"> پیامک (پس از تأیید شماره و رضایت)</label>
                <label>سقف روزانه پیامک <input type="number" min="1" max="10" wire:model="reminders.sms_daily_cap" class="rounded-md dark:bg-gray-800"></label>
                <label>شروع ساعات سکوت <input type="time" wire:model="reminders.quiet_starts_at" class="rounded-md dark:bg-gray-800"></label>
                <label>پایان ساعات سکوت <input type="time" wire:model="reminders.quiet_ends_at" class="rounded-md dark:bg-gray-800"></label>
                <label>ارجاع بی‌پاسخی به مدیر پس از (ساعت) <input type="number" min="1" max="168" wire:model="reminders.escalation_hours" class="rounded-md dark:bg-gray-800"><small>اولین پیگیری خودکار پس از نصف این زمان انجام می‌شود؛ هر کانال حداکثر یک پیگیری تکرارشونده در روز برای هر دستور و گیرنده دارد. ابلاغ جدید و درخواست بررسی مدیر جدا هستند.</small></label>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:.75rem;margin-block:1rem">
                @foreach([6=>'شنبه',0=>'یکشنبه',1=>'دوشنبه',2=>'سه‌شنبه',3=>'چهارشنبه',4=>'پنجشنبه',5=>'جمعه'] as $day=>$label)
                    <label><input type="checkbox" value="{{ $day }}" wire:model="reminders.working_days"> {{ $label }}</label>
                @endforeach
            </div>
            <x-filament::button wire:click="saveReminders" wire:confirm="قواعد اعلان و پیگیری این سازمان تغییر می‌کند؛ مطمئن هستید؟">ذخیره سیاست</x-filament::button>
        </x-filament::section>
        <x-filament::section id="sm-section-sms" heading="تأیید شماره پیامک">
            <p class="text-sm text-gray-500">سازمان و کاربر را در بخش اول انتخاب کنید. فقط پس از احراز مالکیت شماره ثبت‌شده با روشی مستقل تأیید کنید. تغییر شماره، تأیید را بی‌اعتبار می‌کند؛ کاربر جداگانه رضایت خود را ثبت می‌کند. این گزینه ارسال آزمایشی نیست.</p>
            <label><input type="checkbox" wire:model="verifiedPhone"> مالکیت شماره را مستقل بررسی کرده‌ام</label>
            <x-filament::button wire:click="verifyPhone" wire:confirm="وضعیت تأیید شماره همان کاربر تغییر می‌کند و رضایت قبلی پاک می‌شود.">ثبت یا لغو تأیید شماره</x-filament::button>
        </x-filament::section>
        <x-filament::section id="sm-section-bale" heading="بازوی اختصاصی بله">
            <p class="text-sm text-gray-500">سازمان را انتخاب کنید. از بازوی پدر در بله یک بازوی اختصاصی بسازید؛ بازو نباید هم‌زمان در سرویس دیگری استفاده شود. توکن فقط رمزنگاری‌شده ذخیره می‌شود. در حالت خاموش دریافت خودکار متوقف است. فقط دکمه آزمون اتصال، درخواست بررسی بدون ارسال پیام می‌فرستد. فعال‌سازی، دریافت پیام از بازو را آغاز می‌کند.</p>
            <label>توکن جدید (برای حفظ توکن قبلی خالی بگذارید) <input type="password" wire:model="baleToken" autocomplete="new-password" class="rounded-md dark:bg-gray-800"></label>
            <label><input type="checkbox" wire:model="baleEnabled"> بازو فعال شود</label>
            <label><input type="checkbox" wire:model="baleDirectory"> نمایش نام کارکنان و کمیسیون‌های مجاز به مدیر در گفتگوی خصوصی (در حالت خاموش فقط شناسه)</label>
            <label><input type="checkbox" wire:model="baleDetails"> اجازه نمایش عنوان و نتیجه دستورهای غیرمحرمانه پس از رضایت جداگانه هر کاربر</label>
            <x-filament::button wire:click="saveBale" wire:confirm="توکن جدید اتصال کاربران قبلی را لغو می‌کند؛ مطمئن هستید؟">ثبت تنظیم بازو</x-filament::button>
            <x-filament::button color="gray" wire:click="testBaleConnection" wire:confirm="توکن ذخیره‌شده فقط برای بررسی هویت بازو و وضعیت وب‌هوک استفاده شود؟ هیچ پیام یا تغییری در بازو ایجاد نمی‌شود.">آزمون اتصال بازو</x-filament::button>
        </x-filament::section>
        <x-filament::section id="sm-section-delivery" heading="وضعیت ارسال هفت روز اخیر">
            <p class="text-sm text-gray-500">پذیرش درگاه به معنای رسیدن قطعی به دستگاه نیست. نتیجه نامشخص دوباره خودکار ارسال نمی‌شود.</p>
            <div class="sm-table-wrap" style="overflow:auto;margin-block:.6rem"><table role="table" class="sm-responsive-table" style="width:100%;text-align:right"><thead><tr role="row"><th role="columnheader" scope="col">کانال</th><th role="columnheader" scope="col">وضعیت</th><th role="columnheader" scope="col">تعداد</th></tr></thead><tbody>
            @forelse($deliverySummary as $entry)<tr role="row"><td data-label="کانال" role="cell">{{ ['database'=>'داخلی','webpush'=>'پوش','sms'=>'پیامک'][$entry->channel]??$entry->channel }}</td><td data-label="وضعیت" role="cell">{{ ['pending'=>'در صف','sending'=>'در حال تلاش','accepted'=>'ثبت / پذیرفته شده','attempted'=>'تلاش پوش، تحویل نامشخص','uncertain'=>'نامشخص','failed'=>'رد شده','skipped'=>'ارسال نشد'][$entry->state]??$entry->state }}</td><td data-label="تعداد" role="cell">{{ $entry->total }}</td></tr>@empty<tr role="row"><td colspan="3">سابقه ارسال در این سازمان موجود نیست.</td></tr>@endforelse
            </tbody></table></div>
            @if($baleStatus)<p class="text-sm">آخرین بررسی بازوی بله: {{ $baleStatus->last_checked_at?->toJalali()??'هنوز بررسی نشده' }} · {{ $baleStatus->last_result==='ok'?'پاسخ قابل خواندن':'نتیجه نامشخص یا بررسی نشده' }}</p>@endif
        </x-filament::section>
        <x-filament::section id="sm-section-ai" heading="سیاست تحلیل هوشمند دبیرخانه">
            <p class="text-sm text-gray-500">با فعال‌سازی، فقط آمار عددی بدون نام، عنوان یا متن دستور به ارائه‌دهنده هوش مصنوعی ارسال می‌شود. در حالت خاموش، گزارش قطعی از داده‌های محلی تولید می‌شود.</p>
            <label><input type="checkbox" wire:model="ai.is_enabled"> اجازه تحلیل آماری با ارائه‌دهنده</label>
            <label>سقف روزانه هر کاربر <input type="number" min="1" max="50" wire:model="ai.daily_limit" class="rounded-md dark:bg-gray-800"></label>
            <x-filament::button wire:click="saveAi" wire:confirm="اجازه ارسال آمار بدون نام به ارائه‌دهنده و مصرف سهمیه فعال می‌شود.">ثبت سیاست</x-filament::button>
        </x-filament::section>
    </div>
    @include('filament.pages.partials.secretariat-training-play',['trainingSection'=>'setup'])
        </div>
        @include('filament.pages.partials.secretariat-mobile-nav',['active'=>'setup'])
    </div>
</x-filament-panels::page>
