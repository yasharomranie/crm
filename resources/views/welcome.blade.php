<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>FarsiWP | سامانه مدیریت یکپارچه سازمان و گردشگری</title>
    <meta name="description" content="سامانه مدیریت یکپارچه فارسی‌دبلیوپی؛ دستیار هوشمند، بلیت، هتلداری، CRM، پروژه‌ها، فرم‌ساز، منابع انسانی، اسناد و مرکز سئو در یک پنل.">
    @include('partials.pwa-head')
    @fonts
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('landing/farsiwp.css') }}">
</head>
<body class="fw-page" id="top">
    <a class="fw-skip" href="#main">رفتن به محتوای اصلی</a>
    <header class="fw-header">
        <div class="fw-container fw-topbar">
            <a class="fw-brand" href="{{ url('/') }}" aria-label="صفحه اصلی FarsiWP">
                <span class="fw-mark" aria-hidden="true"><i></i><b></b></span>
                <span class="fw-wordmark" dir="ltr">Farsi<span>WP</span></span>
            </a>
            <nav class="fw-toplinks" aria-label="دسترسی سریع">
                <a href="#modules">امکانات سامانه</a><a href="#video">فیلم معرفی</a><a href="#solutions">راهکارها</a>
            </nav>
            <div class="fw-actions">
                <button class="fw-theme" type="button" aria-label="تغییر حالت روشن و تیره" aria-pressed="false" id="fw-theme"><span aria-hidden="true">☾</span></button>
                <a class="fw-btn fw-btn-primary" href="{{ url('/admin/login') }}">ورود به حساب <span aria-hidden="true">←</span></a>
            </div>
        </div>
        <div class="fw-navband">
            <nav class="fw-container fw-nav" aria-label="دسته‌بندی امکانات">
                <a href="#main">صفحه اصلی</a>
                <a href="#modules" data-fw-select="ai">هوش مصنوعی</a>
                <a href="#modules" data-fw-select="tourism">گردشگری و اقامت</a>
                <a href="#modules" data-fw-select="ops">مدیریت سازمانی</a>
                <a href="#modules" data-fw-select="growth">فروش و رشد</a>
                <a href="#faq">سوالات متداول</a>
            </nav>
        </div>
    </header>
    <main id="main">
        <section class="fw-hero fw-container" aria-labelledby="fw-hero-title">
            <div class="fw-hero-copy">
                <span class="fw-eyebrow"><i></i> سامانه مدیریت یکپارچه · ERP</span>
                <h1 id="fw-hero-title">یک کلمه بنویس،<br><em>یک سیستم</em> را به حرکت درآور.</h1>
                <p class="fw-hero-lead">از فروش بلیت و رزرو اقامتگاه تا مدیریت مشتری، تیم، پروژه‌ها و گزارش‌های هوشمند؛ همه فرایندهای کسب‌وکار در یک محیط فارسی و هماهنگ.</p>
                <div class="fw-hero-cta">
                    <a class="fw-btn fw-btn-primary" href="{{ url('/admin/login') }}">ورود به سامانه <span aria-hidden="true">←</span></a>
                    <a class="fw-btn fw-btn-secondary" href="#video"><span class="fw-play-icon" aria-hidden="true">▶</span> تماشای فیلم معرفی</a>
                </div>
                <div class="fw-hero-foot"><span>● یک پنل برای همه بخش‌ها</span><span>● سازگار با موبایل و دسکتاپ</span></div>
            </div>
            <div class="fw-hero-visual" role="img" aria-label="تصویر مفهومی دستیار طلایی FarsiWP در کنار ابزارهای مدیریت و نمودار نمونه">
                <div class="fw-orbit fw-orbit-one"></div><div class="fw-orbit fw-orbit-two"></div>
                <div class="fw-sample fw-sample-top">
                    <span class="fw-sample-icon">✳</span><span><strong>دستیار هوشمند</strong><small>پرسش، تحلیل و گزارش</small></span>
                </div>
                <div class="fw-creature"><i class="fw-ear fw-ear-a"></i><i class="fw-ear fw-ear-b"></i><i class="fw-gloss"></i><span class="fw-eyes"><b></b><b></b></span><i class="fw-cheek fw-cheek-a"></i><i class="fw-cheek fw-cheek-b"></i><i class="fw-mouth"></i></div>
                <div class="fw-sample fw-sample-chart"><small>نمای نمونه گزارش مدیریتی</small><span class="fw-bars" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span><strong>دید یکپارچه عملکرد</strong></div>
                <div class="fw-sample fw-sample-bottom"><span class="fw-sample-icon">✓</span><span><strong>گردش‌کار و وظایف</strong><small>همه مسیرها، یک‌جا</small></span></div>
                <span class="fw-visual-caption">نمای مفهومی محصول</span>
            </div>
        </section>

        <section class="fw-overview" aria-label="معرفی کوتاه">
            <div class="fw-container fw-overview-grid">
                <span><b>۱۶</b> حوزه کاربردی</span><span><b>AI</b> دستیارهای هوشمند</span><span><b>ERP</b> مدیریت یکپارچه</span><span><b>RTL</b> طراحی فارسی</span>
            </div>
        </section>

        <section class="fw-video-section fw-section" id="video" aria-labelledby="fw-video-title">
            <div class="fw-container fw-video-grid">
                <div>
                    <span class="fw-eyebrow fw-eyebrow-light"><i></i> تجربه واقعی محصول</span>
                    <h2 id="fw-video-title">در کمتر از سه دقیقه،<br>با FarsiWP آشنا شوید.</h2>
                    <p>تور تصویری امکانات سامانه با نریشن و زیرنویس فارسی. از دستیارهای هوشمند تا پنل مدیریت و ماژول‌های تخصصی را ببینید.</p>
                    <div class="fw-video-meta"><span>◷ ۲:۵۷ دقیقه</span><span>۱۵ بخش معرفی</span><span>زیرنویس فارسی</span></div>
                    <a class="fw-btn fw-btn-primary" href="{{ url('/admin/login') }}">ورود به محیط کار <span aria-hidden="true">←</span></a>
                </div>
                <div class="fw-video-frame">
                    <video id="fw-product-video" controls playsinline preload="none" poster="{{ asset('landing/media/erp-poster.webp') }}" width="1280" height="720" aria-label="فیلم معرفی امکانات FarsiWP">
                        <source src="{{ asset('landing/media/farsiwp-erp-intro.mp4') }}" type="video/mp4">
                        مرورگر شما از پخش ویدیو پشتیبانی نمی‌کند.
                    </video>
                    <div class="fw-video-caption"><span>فیلم معرفی رسمی FarsiWP</span><a href="{{ asset('landing/media/farsiwp-erp-intro.mp4') }}">باز کردن فایل ویدیو ↗</a></div>
                </div>
            </div>
        </section>

        <section class="fw-section fw-container" id="modules" aria-labelledby="fw-modules-title">
            <div class="fw-section-heading"><span class="fw-eyebrow"><i></i> امکانات در یک نگاه</span><h2 id="fw-modules-title">هر بخش کسب‌وکار، یک ماژول تخصصی</h2><p>از دسته‌بندی‌ها انتخاب کنید و امکانات مرتبط با کارتان را ببینید.</p></div>
            <div class="fw-filters" role="group" aria-label="فیلتر ماژول‌ها">
                <button type="button" data-fw-filter="all" aria-pressed="true">در یک نگاه</button>
                <button type="button" data-fw-filter="ai" aria-pressed="false">هوش مصنوعی</button>
                <button type="button" data-fw-filter="tourism" aria-pressed="false">گردشگری و اقامت</button>
                <button type="button" data-fw-filter="ops" aria-pressed="false">عملیات سازمانی</button>
                <button type="button" data-fw-filter="growth" aria-pressed="false">فروش و رشد</button>
            </div>
            <p class="fw-sr-only" id="fw-filter-status" role="status" aria-live="polite"></p>
            <div class="fw-module-grid" id="fw-module-grid">
                <article class="fw-module" data-fw-group="ai">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l2.5 7.5L22 12l-7.5 2.5L12 22l-2.5-7.5L2 12l7.5-2.5z"/></svg></span>
                    <div class="fw-module-label">مدیریت و گزارش</div><h3>داشبورد مدیریتی</h3>
                    <p>نمای یکپارچه شاخص‌ها، گزارش فعالیت و پایش عملکرد.</p>
                </article>
                <article class="fw-module" data-fw-group="ai">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 7h10v10H7zM9 10h6v4H9zM3 9h4M3 15h4M17 9h4M17 15h4M9 3v4M15 3v4M9 17v4M15 17v4"/></svg></span>
                    <div class="fw-module-label">هوش مصنوعی</div><h3>دستیار هوشمند مدیریتی</h3>
                    <p>پرسش از داده‌های مجاز، تحلیل و گزارش‌گیری؛ مرکز دستیاران تخصصی و اتاق عملیات.</p>
                </article>
                <article class="fw-module" data-fw-group="tourism">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18v4a2 2 0 010 4v4H3v-4a2 2 0 010-4zM15 6v3m0 3v1m0 3v2"/></svg></span>
                    <div class="fw-module-label">بلیت و پذیرش</div><h3>گیشه و فروش بلیت</h3>
                    <p>ثبت فروش، اسکن بلیت، گیت و گزارش‌های گیشه.</p>
                </article>
                <article class="fw-module" data-fw-group="tourism">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15m6-12v15"/></svg></span>
                    <div class="fw-module-label">آزمایشی</div><h3>راهنمای هوشمند گردشگری</h3>
                    <p>معرفی جاذبه‌ها و اشیای قابل شناسایی؛ قابلیت آزمایشی.</p>
                </article>
                <article class="fw-module" data-fw-group="tourism">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12a10 10 0 11-20 0 10 10 0 0120 0zM2 12h20M12 2c5 5 5 15 0 20M12 2c-5 5-5 15 0 20"/></svg></span>
                    <div class="fw-module-label">برنامه سفر</div><h3>تریپ‌پلنر</h3>
                    <p>برنامه‌ریزی تجربه سفر بر اساس جاذبه‌ها و ترجیحات.</p>
                </article>
                <article class="fw-module" data-fw-group="ops">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h8l4 4v14H6zM14 3v5h5M9 12h6m-6 4h6"/></svg></span>
                    <div class="fw-module-label">قراردادها</div><h3>حقوقی و قرارداد</h3>
                    <p>پیش‌نویس قرارداد، دسته‌بندی، پیمانکاران و آرشیو قراردادها.</p>
                </article>
                <article class="fw-module" data-fw-group="ops">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 21V7l8-4 8 4v14M2 21h20M8 11h2m4 0h2m-8 4h2m4 0h2m-5 6v-3h2v3"/></svg></span>
                    <div class="fw-module-label">سازمان</div><h3>زیرساخت سازمانی</h3>
                    <p>مدیریت ساختار، دپارتمان‌ها، تنظیمات و ظاهر پنل.</p>
                </article>
                <article class="fw-module" data-fw-group="ops">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H5v16h14V5h-4M9 3h6v4H9zM8 14l3 3 5-6"/></svg></span>
                    <div class="fw-module-label">فرایندها</div><h3>فرم‌ساز و گردش‌کار</h3>
                    <p>قالب فرم، کارتابل، مسیر تأیید و گزارش ادواری فرم‌ها.</p>
                </article>
                <article class="fw-module" data-fw-group="ops">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12a10 10 0 11-20 0 10 10 0 0120 0zM7 12l3 3 7-7"/></svg></span>
                    <div class="fw-module-label">مدیریت کار</div><h3>وظایف و پروژه‌ها</h3>
                    <p>تعریف پروژه، مسئول، اولویت، مهلت و چک‌لیست تکرارشونده.</p>
                </article>
                <article class="fw-module" data-fw-group="tourism">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-8 9 8v10H3zM9 21v-7h6v7"/></svg></span>
                    <div class="fw-module-label">هتلداری</div><h3>اقامتی و هتلداری</h3>
                    <p>رزرو، رک اتاق، تقویم اشغال، ورود و خروج، تخفیف و پیام رزرو.</p>
                </article>
                <article class="fw-module" data-fw-group="growth">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M15 8a3 3 0 11-6 0 3 3 0 016 0zM5 21v-2a7 7 0 0114 0v2M4 11a2 2 0 100-4m16 4a2 2 0 110-4M2 18v-1a4 4 0 013-4m17 5v-1a4 4 0 00-3-4"/></svg></span>
                    <div class="fw-module-label">ارتباط مشتری</div><h3>CRM و مشتریان</h3>
                    <p>صندوق پیام، پایپ‌لاین فروش، کیف پول، مشتریان تکراری و بازخورد.</p>
                </article>
                <article class="fw-module" data-fw-group="ops">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h7l2 3h10l-3 10H3zM3 7V4h7l2 3h7v3"/></svg></span>
                    <div class="fw-module-label">بایگانی</div><h3>مدیریت اسناد</h3>
                    <p>بایگانی فایل‌ها، پوشه‌بندی و مدیریت اسناد سازمانی.</p>
                </article>
                <article class="fw-module" data-fw-group="ops">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v12H9l-5 4zm5 5h6m-6 3h8"/></svg></span>
                    <div class="fw-module-label">ارتباط تیمی</div><h3>ارتباطات داخلی</h3>
                    <p>پیام‌رسان سازمانی، پیام صوتی و رویدادهای داخلی.</p>
                </article>
                <article class="fw-module" data-fw-group="ops">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12a10 10 0 11-20 0 10 10 0 0120 0zM12 6v6l4 2"/></svg></span>
                    <div class="fw-module-label">منابع انسانی</div><h3>حضور و غیاب</h3>
                    <p>ثبت ورود و خروج، سوابق، رکورد پرسنل و شیفت کاری.</p>
                </article>
                <article class="fw-module" data-fw-group="growth">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 2h10a2 2 0 012 2v16a2 2 0 01-2 2H7a2 2 0 01-2-2V4a2 2 0 012-2zM9 6h6M10 19h4"/></svg></span>
                    <div class="fw-module-label">وب‌اپ</div><h3>وب‌اپ مشتریان</h3>
                    <p>تنظیم طرق ورود مشتری، تجربه کاربری و دامنه اختصاصی.</p>
                </article>
                <article class="fw-module" data-fw-group="growth">
                    <span class="fw-module-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 17v-6h3v6m3 0V7h3v10m3 0V3h3v14"/></svg></span>
                    <div class="fw-module-label">بازاریابی دیجیتال</div><h3>پروژه‌های دیجیتال و سئو</h3>
                    <p>آمار هفتگی، گزارش روزانه، ردیابی کلمات کلیدی و صف اقدامات سئو.</p>
                </article>
            </div>
        </section>

        <section class="fw-section fw-container" id="solutions" aria-labelledby="fw-solutions-title">
            <div class="fw-section-heading"><span class="fw-eyebrow"><i></i> کاربردهای یکپارچه</span><h2 id="fw-solutions-title">از یک درخواست تا اجرای هماهنگ</h2><p>اطلاعات میان بخش‌های مرتبط در یک پنل قابل پیگیری است.</p></div>
            <div class="fw-solution-grid">
                <article class="fw-solution"><span>۰۱ / تجربه مهمان</span><h3>گردشگری و اقامت</h3><p>فروش بلیت، برنامه سفر، رزرو اتاق و ارتباط با مهمان در مسیر خدمت‌رسانی.</p><div class="fw-flow"><b>بلیت</b><i>←</i><b>رزرو</b><i>←</i><b>مهمان</b></div></article>
                <article class="fw-solution"><span>۰۲ / عملیات روزانه</span><h3>مدیریت کارکنان و فرایندها</h3><p>ثبت درخواست، گردش تأیید، وظایف، اسناد و حضور و غیاب در فضای سازمانی.</p><div class="fw-flow"><b>درخواست</b><i>←</i><b>تأیید</b><i>←</i><b>پیگیری</b></div></article>
                <article class="fw-solution"><span>۰۳ / تصمیم‌گیری</span><h3>فروش و رشد دیجیتال</h3><p>پایش معامله، ارتباط مشتری، گزارش‌های پروژه دیجیتال و فرصت‌های سئو.</p><div class="fw-flow"><b>داده</b><i>←</i><b>تحلیل</b><i>←</i><b>اقدام</b></div></article>
            </div>
        </section>

        <section class="fw-section fw-faq fw-container" id="faq" aria-labelledby="fw-faq-title">
            <div><span class="fw-eyebrow"><i></i> راهنمای شروع</span><h2 id="fw-faq-title">سوالات متداول</h2><p>پاسخ کوتاه به سوال‌های رایج کاربران سامانه.</p></div>
            <div class="fw-faq-list">
                <details><summary>برای ورود از کجا باید شروع کنم؟</summary><p>دکمه ورود به حساب شما را به همان صفحه ورود امن فعلی سامانه می‌برد. با حساب سازمانی خود وارد شوید.</p></details>
                <details><summary>آیا سامانه در موبایل در دسترس است؟</summary><p>پنل از طریق مرورگر موبایل و دسکتاپ قابل استفاده است. امکانات قابل دسترسی به نقش و تنظیمات حساب شما بستگی دارند.</p></details>
                <details><summary>امکانات هر کاربر چگونه مشخص می‌شود؟</summary><p>ماژول‌ها و عملیات مجاز بر اساس نقش و سطح دسترسی تعریف‌شده در سازمان نمایش داده می‌شوند.</p></details>
                <details><summary>آیا راهنمای هوشمند گردشگری فعال است؟</summary><p>این بخش آزمایشی است و استفاده از آن به تنظیمات سازمان و دستگاه سازگار وابسته است.</p></details>
            </div>
        </section>
        <section class="fw-container fw-final">
            <div><span class="fw-eyebrow"><i></i> محیط کار شما آماده است</span><h2>همه کارها، یک مسیر روشن.</h2><p>به سامانه مدیریت یکپارچه خود وارد شوید.</p></div>
            <a class="fw-btn fw-btn-primary" href="{{ url('/admin/login') }}">ورود به حساب <span aria-hidden="true">←</span></a>
        </section>
    </main>
    <footer class="fw-footer">
        <div class="fw-container fw-footer-grid">
            <div><span class="fw-wordmark" dir="ltr">Farsi<span>WP</span></span><p>سامانه مدیریت یکپارچه سازمان و گردشگری</p></div>
            <nav aria-label="پیوندهای پایین صفحه"><a href="#modules">امکانات</a><a href="#video">فیلم معرفی</a><a href="#faq">سوالات متداول</a><a href="{{ url('/admin/login') }}">ورود</a></nav>
            <a href="#top" class="fw-back">بازگشت به بالا ↑</a>
        </div>
    </footer>
    <script src="{{ asset('landing/farsiwp.js') }}" defer></script>
    @include('partials.pwa-register')
    @include('partials.pwa-install-prompt')
</body>
</html>
