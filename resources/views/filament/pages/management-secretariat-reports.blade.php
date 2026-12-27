<x-filament-panels::page>
    <div dir="rtl" style="display:grid;gap:1rem">
        <x-filament::section heading="برنامه گزارش شخصی">
            <p class="text-sm text-gray-500">برنامه فقط برای حساب خودتان است. گزارش در زمان تهران و با دسترسی معتبر همان زمان تولید می‌شود. در حال حاضر اعلان داخل پنل ثبت می‌شود. ارسال بیرونی جداگانه تنظیم خواهد شد.</p>
            <form wire:submit="save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:1rem;margin-top:1rem">
                <label>سازمان <select wire:model="company" @disabled($editing) class="rounded-md dark:bg-gray-800"><option value="">انتخاب</option>@foreach($companies as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label>نام گزارش <input wire:model="form.name" maxlength="100" class="rounded-md dark:bg-gray-800" placeholder="گزارش صبحگاهی مدیر"></label>
                <label>نوع گزارش <select wire:model="form.focus" class="rounded-md dark:bg-gray-800">@foreach($focuses as $id=>$label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
                <label>بازه داده <select wire:model="form.period" class="rounded-md dark:bg-gray-800"><option value="all">همه دستورها</option><option value="today">امروز</option><option value="week">این هفته</option><option value="month">این ماه</option></select></label>
                <label>تناوب <select wire:model.live="form.frequency" class="rounded-md dark:bg-gray-800"><option value="daily">روزانه</option><option value="weekly">هفتگی</option><option value="monthly">ماهانه شمسی</option></select></label>
                @if($form['frequency']==='weekly')<label>روز هفته <select wire:model="form.day_of_week" class="rounded-md dark:bg-gray-800">@foreach([6=>'شنبه',0=>'یکشنبه',1=>'دوشنبه',2=>'سه‌شنبه',3=>'چهارشنبه',4=>'پنجشنبه',5=>'جمعه'] as $id=>$label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>@endif
                @if($form['frequency']==='monthly')<label>روز ماه شمسی <input type="number" min="1" max="28" wire:model="form.jalali_day" class="rounded-md dark:bg-gray-800"></label>@endif
                <label>ساعت <input type="time" wire:model="form.time" class="rounded-md dark:bg-gray-800"></label>
                <label><input type="checkbox" wire:model="form.is_active"> برنامه فعال باشد</label>
                <div>@foreach($errors->all() as $error)<p class="text-danger-600">{{ $error }}</p>@endforeach
                    <x-filament::button type="submit">ذخیره برنامه</x-filament::button>
                    @if($editing)<x-filament::button color="gray" type="button" wire:click="clearForm">انصراف</x-filament::button>@endif
                </div>
            </form>
        </x-filament::section>
        <x-filament::section heading="رضایت دریافت پیامک">
            <p class="text-sm text-gray-500">پیامک حاوی اطلاعات محرمانه نیست؛ فقط یادآوری بررسی کارتابل است. شماره ثبت‌شده باید از قبل تأیید شده باشد.</p>
            @foreach($companies as $id=>$name)
                <div style="padding-block:.5rem">{{ $name }}: {{ $preferences->get($id)?->consented_at ? 'رضایت ثبت شده' : 'خاموش' }}
                    <x-filament::button size="sm" wire:click="smsConsent({{ $id }},true)" wire:confirm="رضایت دریافت پیامک یادآوری را ثبت می‌کنید؟">فعال کردن</x-filament::button>
                    <x-filament::button size="sm" color="gray" wire:click="smsConsent({{ $id }},false)">لغو رضایت</x-filament::button>
                </div>
            @endforeach
        </x-filament::section>
        <x-filament::section heading="برنامه‌ها و تاریخچه اجرا">
            @forelse($schedules as $schedule)
                <div style="border-bottom:1px solid #8883;padding-block:1rem">
                    <strong>{{ $schedule->name }}</strong> · {{ $schedule->company->name }} · {{ $schedule->time }} · {{ $schedule->is_active ? 'فعال' : 'غیرفعال' }}
                    <x-filament::button color="gray" size="sm" wire:click="edit({{ $schedule->id }})">ویرایش</x-filament::button>
                    @foreach($schedule->runs as $run)<p class="text-sm text-gray-500">{{ \Morilog\Jalali\Jalalian::fromCarbon($run->slot_date)->format('Y/m/d') }}: {{ $run->status==='generated'?'گزارش تولید شد':'دسترسی نامعتبر؛ ارسال نشد' }}</p>@endforeach
                </div>
            @empty<p>هنوز برنامه‌ای تعریف نشده است.</p>@endforelse
            <a href="{{ \App\Filament\Pages\ManagementSecretariatAssistant::getUrl() }}" class="text-primary-600">مشاهده گزارش به‌روز در دبیر هوشمند</a>
        </x-filament::section>
    </div>
</x-filament-panels::page>
