<?php

use App\Http\Controllers\Auth\BeneficiaryLoginController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\JoinRequestController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\StaffLoginController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MyBookingsController;
use App\Http\Controllers\Rtc\AdmissionController;
use App\Http\Controllers\Rtc\MeetingController;
use App\Http\Controllers\Rtc\WebhookController;
use App\Http\Controllers\Staff\Availability\AvailabilityController;
use App\Http\Controllers\Staff\BookingAdminController;
use App\Http\Controllers\Staff\BookingMeetingController;
use App\Http\Controllers\Staff\Catalog\ServiceController;
use App\Http\Controllers\Staff\Catalog\ServiceEligibilityController;
use App\Http\Controllers\Staff\Catalog\ServiceOrderController;
use App\Http\Controllers\Staff\Catalog\ServiceProviderController;
use App\Http\Controllers\Staff\Catalog\ServiceStatusController;
use App\Http\Controllers\Staff\MeetingSettingsController;
use App\Http\Controllers\Staff\SessionResultAdminController;
use App\Http\Controllers\Staff\SessionResultController;
use App\Http\Controllers\Staff\TeamController;
use App\Http\Controllers\Staff\TeamMemberStatusController;
use App\Http\Controllers\Staff\WhatsAppSettingsController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', HomeController::class)->name('home');

/*
| The website's booking journey (BKE-FR-23): public, rate limited, and refused by
| BookingService while the booking gate is closed. It never signs anyone in.
*/
Route::prefix('booking')->group(function () {
    Route::get('/slots', [BookingController::class, 'slots'])->middleware('throttle:booking-slots')->name('booking.slots');
    Route::post('/start', [BookingController::class, 'start'])->middleware('throttle:booking-start')->name('booking.start');
    Route::post('/resend', [BookingController::class, 'resend'])->middleware('throttle:booking-code')->name('booking.resend');
    Route::post('/confirm', [BookingController::class, 'confirm'])->middleware('throttle:booking-code')->name('booking.confirm');
});

/*
| Meta's delivery webhook (PH-WA-8, REQ-WA-52 to REQ-WA-58): public, without a session
| user, excluded from CSRF protection only, and rate limited. Meta's signature is the
| only authentication.
*/
Route::middleware('throttle:whatsapp-webhook')->withoutMiddleware(PreventRequestForgery::class)->group(function () {
    Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.webhook.verify');
    Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('whatsapp.webhook');
});

/*
| Integrated meetings (ANIS-RTC-005-CONTRACTS 2). Every route answers 404 while RTC_ENABLED is
| false. The participant routes use the session and CSRF token of the ANIS page. The exchange
| (CT-01) is answered on the signalling host only and the admission check on loopback only:
| both run without session, CSRF and cookie encryption, and never create a session.
*/
Route::prefix('rtc')->middleware('auth')->group(function () {
    Route::get('/bookings/{booking}', [MeetingController::class, 'page'])->whereNumber('booking')->name('rtc.meeting');
    Route::get('/bookings/{booking}/state', [MeetingController::class, 'state'])->whereNumber('booking')->middleware('throttle:rtc-state')->name('rtc.state');
    Route::post('/bookings/{booking}/leave', [MeetingController::class, 'leave'])->whereNumber('booking')->middleware('throttle:rtc-join')->name('rtc.leave');
    Route::post('/bookings/{booking}/join', [MeetingController::class, 'join'])->whereNumber('booking')->middleware('throttle:rtc-join')->name('rtc.join');
    Route::post('/grants/{joinId}/activate', [MeetingController::class, 'activate'])->where('joinId', '[A-Za-z0-9_-]{43}')->middleware('throttle:rtc-activate')->name('rtc.activate');
    Route::post('/bookings/{booking}/extend', [MeetingController::class, 'extend'])->whereNumber('booking')->middleware('throttle:rtc-extend')->name('rtc.extend');
});
Route::withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])->group(function () {
    Route::options('/rtc/session', [AdmissionController::class, 'preflight'])->middleware('throttle:rtc-exchange')->name('rtc.exchange.preflight');
    Route::post('/rtc/session', [AdmissionController::class, 'exchange'])->middleware('throttle:rtc-exchange')->name('rtc.exchange');
    Route::get('/internal/rtc/admit', [AdmissionController::class, 'admit'])->name('rtc.admit');
    // R8: media-server webhooks, loopback only (CONTRACTS 4).
    Route::post('/webhooks/rtc/livekit', WebhookController::class)->name('rtc.webhook');
});

/*
| Beneficiaries (patient or companion): phone number + WhatsApp code.
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [BeneficiaryLoginController::class, 'create'])->name('login');
    Route::post('/login', [BeneficiaryLoginController::class, 'store'])->middleware('throttle:login-codes');
    Route::get('/login/verify', [BeneficiaryLoginController::class, 'show'])->name('login.verify');
    Route::post('/login/verify', [BeneficiaryLoginController::class, 'verify']);
    Route::post('/login/resend', [BeneficiaryLoginController::class, 'resend'])->middleware('throttle:login-codes')->name('login.resend');
});

/*
| Staff: email + password, then a two-factor code on WhatsApp.
*/
Route::prefix('staff')->middleware('guest')->group(function () {
    Route::get('/login', [StaffLoginController::class, 'create'])->name('staff.login');
    Route::post('/login', [StaffLoginController::class, 'store'])->middleware('throttle:staff-login');
    Route::get('/verify', [StaffLoginController::class, 'show'])->name('staff.verify');
    Route::post('/verify', [StaffLoginController::class, 'verify']);
    Route::post('/resend', [StaffLoginController::class, 'resend'])->middleware('throttle:login-codes')->name('staff.resend');
    Route::get('/account-status', [StaffLoginController::class, 'status'])->name('staff.status');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:login-codes')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');

    Route::get('/join', [JoinRequestController::class, 'create'])->name('staff.join');
    Route::post('/join', [JoinRequestController::class, 'store'])->middleware('throttle:login-codes');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'redirect'])->name('dashboard');
    Route::get('/portal', [DashboardController::class, 'show'])->middleware('role:beneficiary')->name('portal');
    Route::get('/portal/bookings', [MyBookingsController::class, 'index'])->middleware('role:beneficiary')->name('portal.bookings');
    Route::post('/portal/bookings', [MyBookingsController::class, 'store'])->middleware(['role:beneficiary', 'throttle:booking-claim'])->name('portal.bookings.store');
    Route::get('/staff/dashboard', [DashboardController::class, 'show'])->middleware('role:staff')->name('staff.dashboard');
    Route::post('/logout', LogoutController::class)->name('logout');
});

/*
| Administration (staff area, administrators only).
*/
Route::prefix('staff')->middleware(['auth', 'role:staff', 'can:manage-team'])->group(function () {
    Route::get('/team', [TeamController::class, 'index'])->name('staff.team');
    Route::post('/team', [TeamController::class, 'store'])->name('staff.team.store');
    Route::delete('/team/{member}', [TeamController::class, 'destroy'])->name('staff.team.destroy');
    Route::patch('/team/{member}/status', [TeamMemberStatusController::class, 'update'])->name('staff.team.status');
});

/*
| Administration: services, service provider profiles and eligibility
| (docs/03-design/ANIS-SERVICES-002.md 6). Every route, reading or writing, needs an
| active administrator; writes re-check it under lock. There is no delete route for
| services or profiles, and no public or API route to the catalog.
*/
Route::prefix('staff')->middleware(['auth', 'role:staff', 'can:manage-services'])->group(function () {
    Route::get('/services', [ServiceController::class, 'index'])->name('staff.services.index');
    Route::get('/services/create', [ServiceController::class, 'create'])->name('staff.services.create');
    Route::post('/services', [ServiceController::class, 'store'])->name('staff.services.store');
    Route::get('/services/{service}', [ServiceController::class, 'show'])->name('staff.services.show');
    Route::get('/services/{service}/edit', [ServiceController::class, 'edit'])->name('staff.services.edit');
    Route::put('/services/{service}', [ServiceController::class, 'update'])->name('staff.services.update');
    Route::post('/services/{service}/activate', [ServiceStatusController::class, 'activate'])->name('staff.services.activate');
    Route::post('/services/{service}/deactivate', [ServiceStatusController::class, 'deactivate'])->name('staff.services.deactivate');
    Route::post('/services/{service}/move', ServiceOrderController::class)->name('staff.services.move');

    Route::get('/providers', [ServiceProviderController::class, 'index'])->name('staff.providers.index');
    Route::get('/providers/create', [ServiceProviderController::class, 'create'])->name('staff.providers.create');
    Route::post('/providers', [ServiceProviderController::class, 'store'])->name('staff.providers.store');
    Route::get('/providers/{provider}', [ServiceProviderController::class, 'show'])->name('staff.providers.show');
    Route::put('/providers/{provider}', [ServiceProviderController::class, 'update'])->name('staff.providers.update');

    Route::post('/eligibilities', [ServiceEligibilityController::class, 'store'])->name('staff.eligibilities.store');
    Route::delete('/services/{service}/providers/{provider}', [ServiceEligibilityController::class, 'destroy'])->name('staff.eligibilities.destroy');
});

/*
| Provider availability, leave and general closures (ANIS-AVAILABILITY-001). A provider
| reaches only their own profile and reads closures (P2-D01); an administrator manages
| all. The controller hides the rest, and writes re-check both under lock.
*/
Route::prefix('staff/availability')->middleware(['auth', 'role:staff', 'can:use-availability'])->group(function () {
    Route::get('/', [AvailabilityController::class, 'index'])->name('staff.availability.index');
    Route::get('/{profile}', [AvailabilityController::class, 'show'])->whereNumber('profile')->name('staff.availability.show');
    Route::post('/{profile}/rules', [AvailabilityController::class, 'storeRule'])->whereNumber('profile')->name('staff.availability.rules.store');
    Route::post('/{profile}/leave', [AvailabilityController::class, 'storeLeave'])->whereNumber('profile')->name('staff.availability.leave.store');
    Route::get('/rules/{rule}/edit', [AvailabilityController::class, 'editRule'])->name('staff.availability.rules.edit');
    Route::put('/rules/{rule}', [AvailabilityController::class, 'updateRule'])->name('staff.availability.rules.update');
    Route::delete('/rules/{rule}', [AvailabilityController::class, 'destroyRule'])->name('staff.availability.rules.destroy');
    Route::get('/closures', [AvailabilityController::class, 'closures'])->name('staff.availability.closures');
    Route::post('/closures', [AvailabilityController::class, 'storeClosure'])->middleware('can:manage-availability')->name('staff.availability.closures.store');
    Route::get('/blocks/{block}/edit', [AvailabilityController::class, 'editBlock'])->name('staff.availability.blocks.edit');
    Route::put('/blocks/{block}', [AvailabilityController::class, 'updateBlock'])->name('staff.availability.blocks.update');
    Route::delete('/blocks/{block}', [AvailabilityController::class, 'destroyBlock'])->name('staff.availability.blocks.destroy');
});

/*
| Administration: bookings (BKE-FR-12 to 22), tomorrow's reminders and the readiness of
| the gate. An active administrator only; writes re-check it under lock.
*/
Route::prefix('staff/bookings')->middleware(['auth', 'role:staff', 'can:manage-bookings'])->group(function () {
    Route::get('/', [BookingAdminController::class, 'index'])->name('staff.bookings.index');
    Route::post('/search', [BookingAdminController::class, 'search'])->name('staff.bookings.search');
    Route::get('/reminders', [BookingAdminController::class, 'reminders'])->name('staff.bookings.reminders');
    Route::get('/readiness', [BookingAdminController::class, 'readiness'])->name('staff.bookings.readiness');
    // Open session-result reviews and correction requests, without content (SR-5, SR-6).
    Route::get('/reviews', [SessionResultAdminController::class, 'pending'])->name('staff.bookings.reviews');
    // A booking the administrator enters for a beneficiary (MB-D1 to D7).
    Route::get('/create', [BookingAdminController::class, 'create'])->name('staff.bookings.create');
    Route::post('/', [BookingAdminController::class, 'store'])->name('staff.bookings.store');
    Route::get('/{booking:reference}', [BookingAdminController::class, 'show'])->name('staff.bookings.show');
    Route::post('/{booking:reference}/assign', [BookingAdminController::class, 'assign'])->name('staff.bookings.assign');
    Route::post('/{booking:reference}/reschedule', [BookingAdminController::class, 'reschedule'])->name('staff.bookings.reschedule');
    Route::post('/{booking:reference}/cancel', [BookingAdminController::class, 'cancel'])->name('staff.bookings.cancel');
    Route::post('/{booking:reference}/close', [BookingAdminController::class, 'close'])->name('staff.bookings.close');
    Route::post('/{booking:reference}/resend', [BookingAdminController::class, 'resend'])->name('staff.bookings.resend');
    Route::post('/{booking:reference}/reminded', [BookingAdminController::class, 'reminded'])->name('staff.bookings.reminded');
    Route::post('/{booking:reference}/meeting-link', [BookingAdminController::class, 'setMeetingLink'])->name('staff.bookings.meeting-link');
    Route::post('/{booking:reference}/meeting-link/remove', [BookingAdminController::class, 'removeMeetingLink'])->name('staff.bookings.meeting-link.remove');
    // The booking's integrated meeting (ANIS-RTC-005-CONTRACTS R9 to R11), JSON.
    Route::get('/{booking:reference}/rtc', [BookingMeetingController::class, 'show'])->name('staff.bookings.rtc');
    Route::post('/{booking:reference}/rtc/end', [BookingMeetingController::class, 'end'])->name('staff.bookings.rtc.end');
    Route::post('/{booking:reference}/rtc/switch-to-link', [BookingMeetingController::class, 'switchToLink'])->name('staff.bookings.rtc.switch');
    // Session results (SR-4 to SR-6): documented access, reviews and decisions.
    Route::post('/{booking:reference}/result/view', [SessionResultAdminController::class, 'view'])->name('staff.bookings.result.view');
    Route::post('/{booking:reference}/result/review', [SessionResultAdminController::class, 'openReview'])->name('staff.bookings.result.review');
    Route::post('/{booking:reference}/result/reviews/{review}/approve', [SessionResultAdminController::class, 'approve'])->name('staff.bookings.result.approve');
    Route::post('/{booking:reference}/result/reviews/{review}/reject', [SessionResultAdminController::class, 'reject'])->name('staff.bookings.result.reject');
});

/*
| A provider's own session results (SR-1, SR-3, SR-5). SessionResults checks the booking,
| the assignment and the author under lock.
*/
Route::prefix('staff/sessions')->middleware(['auth', 'role:staff', 'can:record-session-results'])->group(function () {
    Route::get('/', [SessionResultController::class, 'index'])->name('staff.sessions.index');
    Route::get('/{booking:reference}', [SessionResultController::class, 'show'])->name('staff.sessions.show');
    Route::post('/{booking:reference}/result', [SessionResultController::class, 'store'])->name('staff.sessions.store');
    Route::post('/{booking:reference}/correction', [SessionResultController::class, 'correction'])->name('staff.sessions.correction');
});

/*
| Re-enter the password before a sensitive action (Laravel "password.confirm" middleware).
*/
Route::prefix('staff')->middleware(['auth', 'role:staff'])->group(function () {
    Route::get('/confirm-password', [ConfirmPasswordController::class, 'create'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:6,1');
});

/*
| Administration: WhatsApp Cloud API settings (docs/ANIS-WHATSAPP-SETTINGS-001.md, REQ-WA-41).
| Saving secrets, moving management to the panel, switching the mode, the activation and the send test require a password confirmed
| within the last 15 minutes (REQ-WA-42). The timeout is set on these routes only; auth.password_timeout is unchanged.
| The permission is checked before the role, so every non-administrator gets 403 (AC-WA-25).
*/
Route::prefix('staff/settings/whatsapp')->middleware(['auth', 'can:manage-whatsapp', 'role:staff'])->group(function () {
    Route::get('/', [WhatsAppSettingsController::class, 'show'])->name('staff.whatsapp');
    Route::put('/general', [WhatsAppSettingsController::class, 'updateGeneral'])->name('staff.whatsapp.general');
    Route::put('/environments/{environment}', [WhatsAppSettingsController::class, 'updateEnvironment'])->name('staff.whatsapp.environment');

    // Connection test (REQ-WA-35): read-only, no password confirmation. Checking a received test code (REQ-WA-36).
    Route::post('/environments/{environment}/connection-test', [WhatsAppSettingsController::class, 'testConnection'])->name('staff.whatsapp.connection-test');
    // REQ-WA-24: readiness checks on request only; like the connection test, no password confirmation.
    Route::post('/readiness', [WhatsAppSettingsController::class, 'readiness'])->name('staff.whatsapp.readiness');
    Route::post('/send-test/verify', [WhatsAppSettingsController::class, 'verifySendTest'])->name('staff.whatsapp.send-test.verify');

    Route::middleware(RequirePassword::using(null, WhatsAppSettingsController::PASSWORD_CONFIRMATION_SECONDS))->group(function () {
        Route::post('/take-over', [WhatsAppSettingsController::class, 'takeOver'])->name('staff.whatsapp.take-over');
        Route::put('/environments/{environment}/secrets', [WhatsAppSettingsController::class, 'updateSecrets'])->name('staff.whatsapp.secrets');
        Route::put('/webhook-token', [WhatsAppSettingsController::class, 'updateWebhookToken'])->name('staff.whatsapp.webhook-token');

        // Mode switch (REQ-WA-13, REQ-WA-71): review the impact, then switch with acknowledgements.
        Route::post('/mode/review', [WhatsAppSettingsController::class, 'reviewMode'])->name('staff.whatsapp.mode.review');
        Route::put('/mode', [WhatsAppSettingsController::class, 'switchMode'])->name('staff.whatsapp.mode');

        // Activation (REQ-WA-66, REQ-WA-67): review the impact, then activate with the acknowledgements.
        Route::post('/activation/review', [WhatsAppSettingsController::class, 'reviewActivation'])->name('staff.whatsapp.activation.review');
        Route::put('/activation', [WhatsAppSettingsController::class, 'activate'])->name('staff.whatsapp.activation');

        // Send test (REQ-WA-36, AC-WA-44): review the environment and number, then send.
        Route::post('/environments/{environment}/send-test/review', [WhatsAppSettingsController::class, 'reviewSendTest'])->name('staff.whatsapp.send-test.review');
        Route::post('/environments/{environment}/send-test', [WhatsAppSettingsController::class, 'sendTest'])->name('staff.whatsapp.send-test');
    });
});

/*
| Administration: the central default meeting channel (R12, docs/rtc/05-integration/ANIS-RTC-005-CONTRACTS.md 3.7).
| JSON only. It stays reachable while RTC_ENABLED is false: R12 answers notice "switch_off" then (N-01-C07).
| The permission is checked before the role, so every non-administrator gets 403.
*/
Route::prefix('staff/settings/meetings')->middleware(['auth', 'can:manage-meeting-channel', 'role:staff'])->group(function () {
    Route::get('/', [MeetingSettingsController::class, 'show'])->name('staff.settings.meetings');
    Route::put('/', [MeetingSettingsController::class, 'update'])->name('staff.settings.meetings.update');
});
