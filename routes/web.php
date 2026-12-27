<?php

use App\Domain\Seo\WpConnector\WpPluginPackage;
use App\Http\Controllers\AdmissionTicketPrintController;
use App\Http\Controllers\AssistantConversationPrintController;
use App\Http\Controllers\AssistantRunController;
use App\Http\Controllers\BookingGroupInvoiceController;
use App\Http\Controllers\BookingInvoiceController;
use App\Http\Controllers\BookingPaymentController;
use App\Http\Controllers\BookingPrecheckinController;
use App\Http\Controllers\ContractPrintController;
use App\Http\Controllers\CustomerApp\AuthController as CustomerAppAuthController;
use App\Http\Controllers\CustomerApp\BookingController as CustomerAppBookingController;
use App\Http\Controllers\CustomerApp\ProfileController as CustomerAppProfileController;
use App\Http\Controllers\CustomerApp\PublicTripPlanController;
use App\Http\Controllers\CustomerApp\SupportTicketController as CustomerAppSupportTicketController;
use App\Http\Controllers\CustomerApp\TicketController as CustomerAppTicketController;
use App\Http\Controllers\CustomerApp\TripPlannerController as CustomerAppTripPlannerController;
use App\Http\Controllers\CustomerApp\WalletController as CustomerAppWalletController;
use App\Http\Controllers\CustomerApp\WalletTopupController as CustomerAppWalletTopupController;
use App\Http\Controllers\CustomerAppController;
use App\Http\Controllers\DigitalProjectPrintController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\FormSubmissionFileController;
use App\Http\Controllers\FormSubmissionPrintController;
use App\Http\Controllers\GateOfflineSyncController;
use App\Http\Controllers\GuestFeedbackController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\GuideEnrollmentController;
use App\Http\Controllers\HousekeepingSheetController;
use App\Http\Controllers\LeadCaptureController;
use App\Http\Controllers\MapTileController;
use App\Http\Controllers\MessageAttachmentController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReportPrintController;
use App\Http\Controllers\Seo\GoogleOAuthController;
use App\Http\Controllers\SeoPeriodicReportPrintController;
use App\Http\Controllers\VoiceMessageController;
use Illuminate\Support\Facades\Route;

// Local map pictures (a tile pack kept on this server) - see config/services.php.
Route::get('/map-tiles/{z}/{x}/{y}.png', [MapTileController::class, 'show'])
    ->whereNumber(['z', 'x', 'y'])
    ->name('map-tiles');

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth')->group(function () {
    Route::get('/management-secretariat/training/{lesson}/{type}',[\App\Http\Controllers\SecretariatTrainingMediaController::class,'show'])
        ->where(['lesson'=>'[0-9]{2}','type'=>'mp4|vtt'])->middleware(['package:management-secretariat-training','can:management-secretariat-training.access'])->name('management-secretariat.training.media');
    Route::get('/management-secretariat/commission-annex/{submission}',[\App\Http\Controllers\SecretariatCommissionAnnexController::class,'show'])
        ->whereNumber('submission')->middleware('package:management-secretariat-dashboard')->name('management-secretariat.commission-annex');
    Route::get('/management-secretariat/report/pdf',[\App\Http\Controllers\ManagementSecretariatReportController::class,'pdf'])
        ->middleware('package:management-secretariat-dashboard')->name('management-secretariat.report.pdf');
    Route::get('/management-secretariat/report/excel',[\App\Http\Controllers\ManagementSecretariatReportController::class,'excel'])
        ->middleware('package:management-secretariat-dashboard')->name('management-secretariat.report.excel');
    Route::get('/management-secretariat/attachments/{attachment}', [\App\Http\Controllers\ManagementDirectiveAttachmentController::class, 'show'])
        ->whereNumber('attachment')->middleware(['package:management-secretariat-dashboard','can:management-secretariat-dashboard.access'])
        ->name('management-secretariat.attachments.show');
    // Staff tools of the smart guide: photo fingerprints are made in this browser, then saved here.
    Route::middleware('package:guide-settings')->group(function () {
        Route::get('/guide/enroll', [GuideEnrollmentController::class, 'index'])->name('guide.enroll');
        Route::get('/guide/enroll/pending.json', [GuideEnrollmentController::class, 'pending'])->name('guide.enroll.pending');
        Route::post('/guide/enroll/{referenceImage}', [GuideEnrollmentController::class, 'store'])->name('guide.enroll.store');
        Route::post('/guide/enroll/{referenceImage}/failed', [GuideEnrollmentController::class, 'failed'])->name('guide.enroll.failed');
        Route::get('/guide/accuracy', [GuideEnrollmentController::class, 'accuracy'])->name('guide.accuracy');
    });
    Route::get('/documents/{document}/download', [DocumentDownloadController::class, 'current'])
        ->name('documents.download');
    Route::get('/document-versions/{version}/download', [DocumentDownloadController::class, 'version'])
        ->name('document-versions.download');
    Route::get('/bookings/{booking}/invoice', [BookingInvoiceController::class, 'show'])
        ->name('bookings.invoice');
    Route::get('/housekeeping-sheet', [HousekeepingSheetController::class, 'show'])
        ->name('housekeeping-sheet');
    Route::get('/booking-groups/{group}/invoice', [BookingGroupInvoiceController::class, 'show'])
        ->name('booking-groups.invoice');
    Route::get('/contracts/{contract}/print', [ContractPrintController::class, 'show'])
        ->name('contracts.print');
    Route::get('/contracts/{contract}/export-word', [ContractPrintController::class, 'exportWord'])
        ->name('contracts.export-word');
    Route::get('/form-submissions/{submission}/print', [FormSubmissionPrintController::class, 'show'])
        ->name('form-submissions.print');
    Route::get('/form-submissions/{submission}/export-word', [FormSubmissionPrintController::class, 'exportWord'])
        ->name('form-submissions.export-word');
    Route::get('/form-submissions/{submission}/files/{value}', [FormSubmissionFileController::class, 'show'])
        ->name('form-submissions.files.download');
    Route::get('/digital-projects/weekly-report', [DigitalProjectPrintController::class, 'weekly'])
        ->name('digital-projects.weekly-report');
    Route::get('/digital-projects/management-report', [DigitalProjectPrintController::class, 'management'])
        ->name('digital-projects.management-report');
    Route::get('/digital-projects/management-report/excel', [DigitalProjectPrintController::class, 'managementExcel'])
        ->name('digital-projects.management-report.excel');
    Route::get('/digital-projects/{project}/print', [DigitalProjectPrintController::class, 'show'])
        ->name('digital-projects.print');
    Route::get('/reports/print/{token}', [ReportPrintController::class, 'show'])
        ->name('reports.print');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])
        ->name('push-subscriptions.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])
        ->name('push-subscriptions.destroy');
    Route::get('/messages/{message}/attachment', [MessageAttachmentController::class, 'show'])
        ->name('messages.attachment');
    Route::post('/messages/voice-note', [VoiceMessageController::class, 'store'])
        ->name('messages.voice-note.store');
    Route::get('/ai-assistant/run-status', [AssistantRunController::class, 'status'])
        ->name('ai-assistant.run-status')->middleware('package:ai-assistant');
    Route::post('/ai-assistant/stop', [AssistantRunController::class, 'stop'])
        ->name('ai-assistant.stop')->middleware('package:ai-assistant');
    Route::get('/ai-assistant/conversations/{conversation}/print', [AssistantConversationPrintController::class, 'show'])
        ->name('ai-assistant.conversation.print')->middleware('package:ai-assistant');
    Route::get('/admission-orders/{order}/print', [AdmissionTicketPrintController::class, 'order'])
        ->name('admission-orders.print');
    Route::get('/admission-tickets/{ticket}/print', [AdmissionTicketPrintController::class, 'show'])
        ->name('admission-tickets.print');
    Route::get('/gate-scanner/{gate}/sync-package', [GateOfflineSyncController::class, 'pullPackage'])
        ->name('gate-scanner.sync-package')->middleware('package:gate-scanner');
    Route::post('/gate-scanner/{gate}/sync-scans', [GateOfflineSyncController::class, 'pushScans'])
        ->name('gate-scanner.sync-scans')->middleware('package:gate-scanner');

    // مرکز سئو: Search Console OAuth. The callback has no {project}
    // route parameter - Google redirects here with only ?state=&code=,
    // so GoogleOAuthController::callback() recovers the project id from
    // the state value it itself generated in redirect().
    Route::get('/seo/google/redirect/{project}', [GoogleOAuthController::class, 'redirect'])
        ->name('seo.google.redirect')->middleware('package:seo-dashboard');
    Route::get('/seo/google/callback', [GoogleOAuthController::class, 'callback'])
        ->name('seo.google.callback')->middleware('package:seo-dashboard');
    Route::get('/seo/wp-plugin.zip', function (WpPluginPackage $package) {
        return response()->download($package->zipPath(), WpPluginPackage::SLUG.'-'.$package->version().'.zip', ['Content-Type' => 'application/zip']);
    })->middleware(['can:seo-projects.view_any', 'package:seo-dashboard'])->name('seo.wp-plugin.download');
    Route::get('/seo-periodic-reports/{seoPeriodicReport}/print', [SeoPeriodicReportPrintController::class, 'show'])
        ->name('seo-periodic-reports.print')->middleware('package:seo-dashboard');
});

// Screenshot-illustrated walkthrough of the panel, linked from the admin
// user menu (see AdminPanelProvider) - a plain static view, not a Filament
// page, so it renders as its own full document instead of being wrapped in
// the panel's chrome. Kept out of the 'auth' group above: that middleware's
// default guest redirect targets a route named 'login', which doesn't
// exist in this app (Filament's own is 'filament.admin.auth.login'), so it
// 500s instead of redirecting - checking manually here sidesteps that.
// The smart tourism guide's phone-facing endpoints (public; they answer 404 while the guide is switched off).
Route::get('/app/guide', [GuideController::class, 'scanner'])->name('guide.scanner')->middleware('package:guide-settings');
Route::prefix('guide')->name('guide.')->middleware('package:guide-settings')->group(function () {
    Route::get('/data.json', [GuideController::class, 'data'])->middleware('throttle:60,1')->name('data');
    Route::post('/events', [GuideController::class, 'event'])->middleware('throttle:240,1')->name('events');
});

Route::get('/system-guide', function () {
    return auth()->check()
        ? view('system-guide')
        : redirect()->route('filament.admin.auth.login');
})->name('system-guide');

// The REST API reference used to live on its own page here - now folded
// into system-guide's own "REST API برای سامانه‌های بیرونی" chapter, so
// any bookmarked/shared link still lands somewhere useful instead of 404ing.
Route::redirect('/api-docs', '/system-guide#ch-13');

// Public lead-capture forms (admin-managed via the "فرم‌های جذب سرنخ"
// Filament resource) - no login; each submission becomes a Guest + a
// NewLead Deal, see App\Domain\Crm\LeadCaptureService.
Route::get('/lead/{leadCaptureForm:slug}', [LeadCaptureController::class, 'show'])->name('lead-capture.show')->middleware('package:lead-capture-forms');
Route::post('/lead/{leadCaptureForm:slug}', [LeadCaptureController::class, 'store'])
    ->middleware(['throttle:lead-capture', 'package:lead-capture-forms'])->name('lead-capture.store');

// The public, installable گنجنامه customer app - its own PWA identity
// (separate manifest/service worker from the staff admin one; see
// resources/views/partials/customer-app-pwa-head.blade.php), no login.
// Content is fully admin-managed via the "وب‌اپ مشتریان" Filament
// resources (WebAppBanner/WebAppSection/WebAppSectionItem).
Route::get('/app', [CustomerAppController::class, 'index'])->name('customer-app')->middleware('package:web-app-sections');

// Customer-app auth (see config/auth.php's "customer" guard and
// App\Http\Controllers\CustomerApp\AuthController) - deliberately its own
// route group, never the staff 'auth' middleware group above: a customer
// session must never satisfy an admin-panel auth check, and vice versa.
Route::prefix('app/auth')->name('customer-app.auth.')->middleware('package:web-app-sections')->group(function () {
    Route::get('/login', [CustomerAppAuthController::class, 'showLogin'])
        ->middleware('guest:customer')->name('login');
    Route::post('/otp/request', [CustomerAppAuthController::class, 'requestOtp'])
        ->middleware(['guest:customer', 'throttle:customer-otp'])->name('otp.request');
    Route::post('/otp/verify', [CustomerAppAuthController::class, 'verifyOtp'])
        ->middleware('guest:customer')->name('otp.verify');
    Route::post('/register', [CustomerAppAuthController::class, 'register'])
        ->middleware('guest:customer')->name('register');
    Route::post('/login', [CustomerAppAuthController::class, 'loginWithPassword'])
        ->middleware('guest:customer')->name('login.attempt');
    Route::get('/google/redirect', [CustomerAppAuthController::class, 'redirectToGoogle'])
        ->middleware('guest:customer')->name('google.redirect');
    Route::get('/google/callback', [CustomerAppAuthController::class, 'googleCallback'])
        ->middleware('guest:customer')->name('google.callback');
    Route::post('/logout', [CustomerAppAuthController::class, 'logout'])
        ->middleware('auth:customer')->name('logout');
});

// Customer-app account features - "سفارش‌های من" etc. - all behind the
// 'customer' guard (see config/auth.php), never the staff 'auth' group.
// Post-checkout survey behind the signed link texted to the guest.
Route::match(['get', 'post'], '/feedback/{feedback}', [GuestFeedbackController::class, 'show'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('guest-feedback.show')->middleware('package:guest-feedback');

// Online payment of a booking from the link the front desk sent. The
// callback must be declared before the {token} routes so "callback" is not
// read as a token.
Route::get('/pay/callback', [BookingPaymentController::class, 'callback'])->name('booking-pay.callback');
Route::get('/pay/{token}', [BookingPaymentController::class, 'show'])->name('booking-pay.show');
Route::post('/pay/{token}', [BookingPaymentController::class, 'start'])->middleware('throttle:20,1')->name('booking-pay.start');

// Online pre-registration from the link sent with the booking.
Route::get('/checkin/{token}', [BookingPrecheckinController::class, 'show'])->name('booking-precheckin.show');
Route::post('/checkin/{token}', [BookingPrecheckinController::class, 'store'])->middleware('throttle:20,1')->name('booking-precheckin.store');

// Read-only page behind a trip plan's share link.
Route::get('/trip/{token}', [PublicTripPlanController::class, 'show'])->name('trip-plan.public')->middleware('package:trip-planner-settings');

// Where the payment gateway sends the customer back after paying.
Route::get('/app/wallet/topup/callback', [CustomerAppWalletTopupController::class, 'callback'])->name('customer-app.wallet.topup.callback')->middleware('package:wallet-settings');

Route::middleware(['package:web-app-sections', 'auth:customer'])->prefix('app')->name('customer-app.')->group(function () {
    Route::get('/profile', [CustomerAppProfileController::class, 'index'])->name('profile');
    Route::post('/profile/consents', [CustomerAppProfileController::class, 'updateConsents'])->name('profile.consents');
    Route::get('/bookings', [CustomerAppBookingController::class, 'index'])->name('bookings');
    Route::post('/bookings', [CustomerAppBookingController::class, 'store'])->name('bookings.store');
    Route::get('/wallet', [CustomerAppWalletController::class, 'index'])->name('wallet')->middleware('package:wallet-settings');
    Route::post('/wallet/topup', [CustomerAppWalletTopupController::class, 'store'])->name('wallet.topup')->middleware('package:wallet-settings');
    Route::get('/tickets', [CustomerAppTicketController::class, 'index'])->name('tickets');
    Route::post('/tickets', [CustomerAppTicketController::class, 'store'])->name('tickets.store');
    Route::get('/support', [CustomerAppSupportTicketController::class, 'index'])->name('support');
    Route::post('/support', [CustomerAppSupportTicketController::class, 'store'])->name('support.store');
    Route::get('/support/{ticket}', [CustomerAppSupportTicketController::class, 'show'])->name('support.show');
    Route::post('/support/{ticket}/rating', [CustomerAppSupportTicketController::class, 'rate'])->name('support.rate');
    Route::post('/support/{ticket}/replies', [CustomerAppSupportTicketController::class, 'reply'])->name('support.reply');
    Route::get('/trip-planner', [CustomerAppTripPlannerController::class, 'index'])->name('trip-planner')->middleware('package:trip-planner-settings');
    Route::post('/trip-planner', [CustomerAppTripPlannerController::class, 'store'])->middleware('throttle:trip-planner')->name('trip-planner.store')->middleware('package:trip-planner-settings');
    Route::get('/trip-planner/{plan}', [CustomerAppTripPlannerController::class, 'show'])->name('trip-planner.show')->middleware('package:trip-planner-settings');
    Route::post('/trip-planner/{plan}/items', [CustomerAppTripPlannerController::class, 'storeItem'])->name('trip-planner.items.store')->middleware('package:trip-planner-settings');
    Route::delete('/trip-planner/{plan}/items/{item}', [CustomerAppTripPlannerController::class, 'destroyItem'])->name('trip-planner.items.destroy')->middleware('package:trip-planner-settings');
    Route::post('/trip-planner/{plan}/items/{item}/move', [CustomerAppTripPlannerController::class, 'moveItem'])->name('trip-planner.items.move')->middleware('package:trip-planner-settings');
    Route::post('/trip-planner/{plan}/days/{day}/regenerate', [CustomerAppTripPlannerController::class, 'regenerateDay'])->whereNumber('day')->name('trip-planner.days.regenerate')->middleware('package:trip-planner-settings');
    Route::post('/trip-planner/{plan}/rating', [CustomerAppTripPlannerController::class, 'rate'])->name('trip-planner.rate')->middleware('package:trip-planner-settings');
    Route::post('/trip-planner/{plan}/share', [CustomerAppTripPlannerController::class, 'share'])->name('trip-planner.share')->middleware('package:trip-planner-settings');
    Route::delete('/trip-planner/{plan}/share', [CustomerAppTripPlannerController::class, 'unshare'])->name('trip-planner.unshare')->middleware('package:trip-planner-settings');
    Route::get('/trip-planner/{plan}/calendar.ics', [CustomerAppTripPlannerController::class, 'calendar'])->name('trip-planner.calendar')->middleware('package:trip-planner-settings');
});


// Capture-only fixture login. Never merged into the release candidate.
if (getenv('GITHUB_ACTIONS')==='true' && app()->environment('local')
    && config('database.default')==='sqlite'
    && config('database.connections.sqlite.database')===getenv('RUNNER_TEMP').'/secretariat.sqlite') {
    \Illuminate\Support\Facades\Route::get('/__secretariat_capture/{role}/{nonce}',function(\Illuminate\Http\Request $request,string $role,string $nonce) {
        abort_unless($request->ip()==='127.0.0.1',403);
        $fixture=json_decode(file_get_contents(getenv('RUNNER_TEMP').'/secretariat-fixture.json'),true,512,JSON_THROW_ON_ERROR);
        abort_unless(in_array($role,['chair','manager','worker','secretary','subworker','dev'],true)
            && hash_equals($fixture['nonce'],$nonce),403);
        $user=\App\Models\User::whereKey($fixture['users'][$role])->where('email',$role.'@example.test')->where('is_active',true)->firstOrFail();
        \Illuminate\Support\Facades\Auth::login($user);
        $request->session()->regenerate();
        return redirect($role==='dev'?'/admin/management-secretariat-setup':'/admin/management-secretariat-dashboard');
    })->where(['role'=>'[a-z]+','nonce'=>'[a-f0-9]{32}']);
}
