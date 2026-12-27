<?php

use App\Enums\PackageTier;

/*
|--------------------------------------------------------------------------
| بسته‌های نرم‌افزار (برنزی / نقره‌ای / طلایی)
|--------------------------------------------------------------------------
|
| هر ماژول (همان کلیدهای config/access-control.php) حداقل بسته‌ای دارد که
| لازم است. همهٔ بسته‌ها به ماژول‌های پایه دسترسی دارند؛ بسته‌های بالاتر
| ماژول‌ها و امکانات بیشتری باز می‌کنند. این فقط پیش‌نویس اولیه است و مالک
| محصول آن را اصلاح می‌کند. تست «PackageTiersTest» تضمین می‌کند هر ماژول
| جدید در همین فایل صریحاً جایگاه داشته باشد.
|
| بستهٔ فعلی هر نصب را فقط نقش «برنامه‌نویس» در صفحهٔ «بسته و مجوز» تعیین می‌کند.
|
*/
return [

    // بستهٔ پیش‌فرض نصب‌هایی که هنوز بسته‌ای برایشان انتخاب نشده (نصب‌های موجود تغییری نمی‌بینند).
    'default_tier' => PackageTier::Gold->value,

    // ماژولی که در فهرست پایین نباشد (نباید پیش بیاید؛ تست جلویش را می‌گیرد) این بسته را لازم دارد.
    'unlisted_tier' => PackageTier::Gold->value,

    // امکان‌های داخل ماژول‌ها که از خود ماژول بسته بالاتری می‌خواهند (فقط ماژول‌های مبتنی بر منبع).
    'action_tiers' => [
        'delete_any' => PackageTier::Silver->value,
    ],

    // حداقل بستهٔ هر ماژول.
    'modules' => [
        // برنزی (پایه)
        'companies' => PackageTier::Bronze->value,
        'departments' => PackageTier::Bronze->value,
        'users' => PackageTier::Bronze->value,
        'tags' => PackageTier::Bronze->value,
        'roles' => PackageTier::Bronze->value,
        'work-shifts' => PackageTier::Bronze->value,
        'attendance-records' => PackageTier::Bronze->value,
        'documents' => PackageTier::Bronze->value,
        'document-folders' => PackageTier::Bronze->value,
        'tasks' => PackageTier::Bronze->value,
        'projects' => PackageTier::Bronze->value,
        'rooms' => PackageTier::Bronze->value,
        'room-types' => PackageTier::Bronze->value,
        'bookings' => PackageTier::Bronze->value,
        'charge-items' => PackageTier::Bronze->value,
        'handover-notes' => PackageTier::Bronze->value,
        'room-blocks' => PackageTier::Bronze->value,
        'lost-items' => PackageTier::Bronze->value,
        'cancellation-policies' => PackageTier::Bronze->value,
        'guests' => PackageTier::Bronze->value,
        'deals' => PackageTier::Bronze->value,
        'guest-tickets' => PackageTier::Bronze->value,
        'contracts' => PackageTier::Bronze->value,
        'contractors' => PackageTier::Silver->value,
        'contract-categories' => PackageTier::Bronze->value,
        'events' => PackageTier::Bronze->value,
        'test-data-tools' => PackageTier::Bronze->value,
        'server-error-log' => PackageTier::Bronze->value,
        'messenger' => PackageTier::Bronze->value,
        'my-attendance' => PackageTier::Bronze->value,
        'today-arrivals' => PackageTier::Bronze->value,
        'room-rack' => PackageTier::Bronze->value,
        'sales-pipeline' => PackageTier::Bronze->value,
        'document-browser' => PackageTier::Bronze->value,
        'production-deploy' => PackageTier::Bronze->value,
        'cashier' => PackageTier::Bronze->value,
        'license-packages' => PackageTier::Bronze->value,
        'panel-appearance' => PackageTier::Bronze->value,
        // نقره‌ای
        'form-templates' => PackageTier::Silver->value,
        'form-submissions' => PackageTier::Silver->value,
        'workflow-definitions' => PackageTier::Silver->value,
        'task-checklist-templates' => PackageTier::Silver->value,
        'booking-groups' => PackageTier::Silver->value,
        'sales-channels' => PackageTier::Silver->value,
        'channel-allotments' => PackageTier::Silver->value,
        'price-rules' => PackageTier::Silver->value,
        'stay-discounts' => PackageTier::Silver->value,
        'booking-promo-codes' => PackageTier::Silver->value,
        'rate-plans' => PackageTier::Silver->value,
        'waitlist-entries' => PackageTier::Silver->value,
        'guest-feedback' => PackageTier::Silver->value,
        'guest-segments' => PackageTier::Silver->value,
        'lead-capture-forms' => PackageTier::Silver->value,
        'ticketing-products' => PackageTier::Silver->value,
        'ticketing-variants' => PackageTier::Silver->value,
        'orders' => PackageTier::Silver->value,
        'ticketing-gates' => PackageTier::Silver->value,
        'ticketing-discount-codes' => PackageTier::Silver->value,
        'digital-projects' => PackageTier::Silver->value,
        'web-app-banners' => PackageTier::Silver->value,
        'web-app-sections' => PackageTier::Silver->value,
        'digital-project-logs' => PackageTier::Silver->value,
        'digital-project-weekly-entry' => PackageTier::Silver->value,
        'channel-manager-dashboard' => PackageTier::Silver->value,
        'booking-message-settings' => PackageTier::Silver->value,
        'hotel-reports' => PackageTier::Silver->value,
        'occupancy-calendar' => PackageTier::Silver->value,
        'night-audit' => PackageTier::Silver->value,
        'customer-value-report' => PackageTier::Silver->value,
        'communication-inbox' => PackageTier::Silver->value,
        'duplicate-guests' => PackageTier::Silver->value,
        'periodic-form-report' => PackageTier::Silver->value,
        'wallet-liability-report' => PackageTier::Silver->value,
        'wallet-settings' => PackageTier::Silver->value,
        'payment-gateway-settings' => PackageTier::Silver->value,
        'sms-settings' => PackageTier::Silver->value,
        'ticketing-reports' => PackageTier::Silver->value,
        'gate-scanner' => PackageTier::Silver->value,
        'web-app-domain-settings' => PackageTier::Silver->value,
        'customer-app-google-settings' => PackageTier::Silver->value,
        'customer-app-auth-settings' => PackageTier::Silver->value,
        'customer-app-nav-settings' => PackageTier::Silver->value,
        // طلایی (کامل)
        'management-secretariat-setup' => PackageTier::Gold->value,
        'management-secretariat-assistant' => PackageTier::Gold->value,
        'management-secretariat-reports' => PackageTier::Gold->value,
        'management-secretariat-training' => PackageTier::Gold->value,
        'management-secretariat-dashboard' => PackageTier::Gold->value,
        'management-directive-create' => PackageTier::Gold->value,
        'deal-automation-rules' => PackageTier::Gold->value,
        'ai-providers' => PackageTier::Gold->value,
        'ai-scheduled-reports' => PackageTier::Gold->value,
        'external-api-clients' => PackageTier::Gold->value,
        'guide-sites' => PackageTier::Gold->value,
        'guide-zones' => PackageTier::Gold->value,
        'guide-objects' => PackageTier::Gold->value,
        'guide-reference-images' => PackageTier::Gold->value,
        'guide-videos' => PackageTier::Gold->value,
        'seo-projects' => PackageTier::Gold->value,
        'seo-opportunities' => PackageTier::Gold->value,
        'seo-wp-posts' => PackageTier::Gold->value,
        'seo-keyword-profiles' => PackageTier::Gold->value,
        'seo-keyword-suggestions' => PackageTier::Gold->value,
        'seo-content-items' => PackageTier::Gold->value,
        'seo-tracked-keywords' => PackageTier::Gold->value,
        'seo-technical-audits' => PackageTier::Gold->value,
        'seo-periodic-reports' => PackageTier::Gold->value,
        'attractions' => PackageTier::Gold->value,
        'ai-assistants-hub' => PackageTier::Gold->value,
        'ai-mission-room' => PackageTier::Gold->value,
        'ai-team-map' => PackageTier::Gold->value,
        'ai-assistant-usage-dashboard' => PackageTier::Gold->value,
        'whatsapp-settings' => PackageTier::Gold->value,
        'ai-assistant' => PackageTier::Gold->value,
        'guide-settings' => PackageTier::Gold->value,
        'contract-assistant' => PackageTier::Gold->value,
        'seo-google-settings' => PackageTier::Gold->value,
        'seo-dashboard' => PackageTier::Gold->value,
        'seo-rank-tracker-settings' => PackageTier::Gold->value,
        'seo-pillar-cluster-map' => PackageTier::Gold->value,
        'seo-action-queue' => PackageTier::Gold->value,
        'seo-sitemap-analyzer' => PackageTier::Gold->value,
        'seo-wp-fleet' => PackageTier::Gold->value,
        'seo-content-gaps' => PackageTier::Gold->value,
        'seo-traffic-breakdown' => PackageTier::Gold->value,
        'seo-alert-settings' => PackageTier::Gold->value,
        'trip-planner-report' => PackageTier::Gold->value,
        'trip-planner-settings' => PackageTier::Gold->value,
    ],

];
