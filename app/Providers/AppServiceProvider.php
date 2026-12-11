<?php

namespace App\Providers;

use App\Models\User;
use App\PhoneNumber;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Booking\BookingImpact;
use App\Services\Rtc\LiveKitProvider;
use App\Services\Rtc\RtcProvider;
use App\UserRole;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(RtcProvider::class, LiveKitProvider::class);
        // The real impact check (BKE-FR-21).
        $this->app->bind(AvailabilityImpact::class, BookingImpact::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /*
         * Every request that sends a WhatsApp code or an email costs money and
         * can be abused, so limit them per network address.
         */
        RateLimiter::for('login-codes', function (Request $request) {
            $tooMany = fn () => back()->withInput()->withErrors([
                'throttle' => 'محاولات كثيرة خلال وقت قصير. انتظر دقيقة ثم حاول مجدداً.',
            ]);

            return [
                Limit::perMinute(10)->by('minute:'.$request->ip())->response($tooMany),
                Limit::perHour(40)->by('hour:'.$request->ip())->response($tooMany),
            ];
        });

        /*
         * Staff password attempts are also locked per email after five
         * failures (StaffLoginRequest::throttleKey); this only caps floods.
         */
        RateLimiter::for('staff-login', fn (Request $request) => Limit::perMinute(20)->by($request->ip())->response(
            fn () => back()->withInput()->withErrors(['throttle' => 'محاولات كثيرة خلال وقت قصير. انتظر دقيقة ثم حاول مجدداً.']),
        ));

        // The public booking journey (BKE-FR-23), per network address, and per number when
        // a slot is requested. The code's own limits are in BookingService.
        RateLimiter::for('booking-slots', fn (Request $request) => Limit::perMinute(60)->by('booking-slots:'.$request->ip()));
        RateLimiter::for('booking-code', fn (Request $request) => Limit::perMinute(20)->by('booking-code:'.$request->ip()));
        RateLimiter::for('booking-start', function (Request $request) {
            $phone = $request->input('phone');
            $phone = is_string($phone) ? (PhoneNumber::normalize($phone) ?? '') : '';

            return array_values(array_filter([
                Limit::perMinute(10)->by('booking-start:minute:'.$request->ip()),
                Limit::perHour(40)->by('booking-start:hour:'.$request->ip()),
                $phone !== '' ? Limit::perHour(15)->by('booking-start:phone:'.hash('sha256', $phone)) : null,
            ]));
        });

        // "My bookings": a reference must not be guessable.
        RateLimiter::for('booking-claim', fn (Request $request) => [
            Limit::perMinute(5)->by('booking-claim:minute:'.$request->user()?->getKey()),
            Limit::perDay(30)->by('booking-claim:day:'.$request->user()?->getKey()),
        ]);

        /*
         * Meta's delivery webhook (REQ-WA-58), per network address and before the
         * signature is checked, so forged requests are capped too. Meta sends again
         * what was refused with 429.
         */
        RateLimiter::for('whatsapp-webhook', fn (Request $request) => Limit::perMinute(600)->by('whatsapp-webhook:'.$request->ip()));

        /** Integrated meetings (ANIS-RTC-005-CONTRACTS 1): the PoC values, per user; the exchange per address. */
        RateLimiter::for('rtc-join', fn (Request $request) => Limit::perMinute(60)->by('rtc-join:'.$request->user()?->getKey()));
        RateLimiter::for('rtc-activate', fn (Request $request) => Limit::perMinute(120)->by('rtc-activate:'.$request->user()?->getKey()));
        RateLimiter::for('rtc-extend', fn (Request $request) => Limit::perMinute(120)->by('rtc-extend:'.$request->user()?->getKey()));
        // R2 is polled by the meeting page (on load, on reconnection and on room events).
        RateLimiter::for('rtc-state', fn (Request $request) => Limit::perMinute(120)->by('rtc-state:'.$request->user()?->getKey()));
        RateLimiter::for('rtc-exchange', fn (Request $request) => Limit::perMinute(60)->by('rtc-exchange:'.$request->ip()));

        ResetPassword::toMailUsing(function (User $user, string $token): MailMessage {
            $url = route('password.reset', ['token' => $token, 'email' => $user->email]);

            return (new MailMessage)
                ->subject('استعادة كلمة المرور')
                ->greeting('السلام عليكم '.$user->name)
                ->line('وصلنا طلب لاستعادة كلمة المرور لحسابك في بوابة فريق العمل.')
                ->action('تعيين كلمة مرور جديدة', $url)
                ->line('صلاحية الرابط ساعة واحدة. إن لم تطلب ذلك فتجاهل هذه الرسالة.');
        });

        /** Approving, adding and suspending team members is reserved for administrators. */
        Gate::define('manage-team', fn (User $user): bool => $user->role === UserRole::Admin);

        /** WhatsApp Cloud API settings: a separate permission, held by administrators for now (REQ-WA-40). */
        Gate::define('manage-whatsapp', fn (User $user): bool => $user->role === UserRole::Admin);

        /** Services and service providers (ANIS-DEV-DEC-004): an active administrator; writes re-check it under lock. */
        Gate::define('manage-services', fn (User $user): bool => $user->role === UserRole::Admin && $user->isActive());

        /** Provider availability and general closures (ANIS-AVAILABILITY-001 4): an active administrator; writes re-check it under lock. */
        Gate::define('manage-availability', fn (User $user): bool => $user->role === UserRole::Admin && $user->isActive());

        /** Own availability (P2-D01, AVL-FR-03): an administrator, or an active provider with a profile; AvailabilityService checks whose it is under lock. */
        Gate::define('use-availability', fn (User $user): bool => $user->isActive() && ($user->role === UserRole::Admin
            || ($user->role->canProvideServices() && $user->serviceProvider()->exists())));

        /** Bookings and beneficiary data (BKE-FR-25 and 26): an active administrator; writes re-check it under lock. */
        Gate::define('manage-bookings', fn (User $user): bool => $user->role === UserRole::Admin && $user->isActive());

        /** The central default meeting channel (ANIS-RTC-005-CONTRACTS R12): the manage-bookings rule; RtcChannelSetting re-checks it under lock. */
        Gate::define('manage-meeting-channel', fn (User $user): bool => $user->role === UserRole::Admin && $user->isActive());

        /** Session results of one's own sessions (SR-3): an active provider; SessionResults checks the booking under lock. */
        Gate::define('record-session-results', fn (User $user): bool => $user->isActive() && $user->role->canProvideServices());

        View::share('waNumber', config('services.whatsapp.number'));
    }
}
