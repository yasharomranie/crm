<x-filament-panels::page>
    <div class="secretariat-app" dir="rtl" data-secretariat-page="training">
        @include('filament.pages.partials.secretariat-mobile-styles')
        <div class="sm-content">
    <div dir="rtl" class="secretariat-management-ui">
        @include('filament.pages.partials.secretariat-management-styles')
        <x-filament::section heading="فیلم‌های راه‌اندازی و استفاده">
            <p class="text-sm text-gray-500">آموزش‌های در دسترس براساس نقش شما. فیلم‌های آماده، محیط واقعی نسخه آزمایشی با داده‌های نمونه را نشان می‌دهند. زیرنویس فارسی روی فیلم درج شده و فایل زیرنویس جداگانه هم در پخش‌کننده موجود است.</p>
            <p class="text-xs text-gray-500" dir="ltr">Powered by <a href="https://huggingface.co/mehdi-hf/tiny-ava" rel="noopener" target="_blank">tiny-ava (Mehdi Allahyari / OncillaAI)</a> · CC BY 4.0</p>
            <p class="text-sm">{{ collect($lessons)->where('ready',true)->count() }} فیلم آماده از {{ count($lessons) }} درس مجاز.</p>
        </x-filament::section>
        <div class="sm-training-grid">
        @foreach($lessons as $id=>$lesson)
            <x-filament::section :heading="$id.' | '.$lesson['title']">
                <div id="lesson-{{ $id }}">
                    @if($lesson['ready'])
                        <video controls playsinline preload="none" style="width:100%;max-width:1000px;aspect-ratio:16/9;background:#111;border-radius:12px">
                            <source src="{{ route('management-secretariat.training.media',['lesson'=>str_pad((string)$id,2,'0',STR_PAD_LEFT),'type'=>'mp4']) }}" type="video/mp4">
                            <track kind="captions" srclang="fa" label="فارسی (اختیاری)" src="{{ route('management-secretariat.training.media',['lesson'=>str_pad((string)$id,2,'0',STR_PAD_LEFT),'type'=>'vtt']) }}">
                        </video>
                    @else
                        <p class="text-sm text-gray-500">فیلم هنوز تحویل و تأیید نشده است.</p>
                    @endif
                </div>
            </x-filament::section>
        @endforeach
        </div>
    </div>
        </div>
        @include('filament.pages.partials.secretariat-mobile-nav',['active'=>'training'])
    </div>
</x-filament-panels::page>
