<?php

namespace App\Http\Controllers\Auth;

use App\AccountStatus;
use App\CodeChannel;
use App\CodePurpose;
use App\Http\Controllers\Auth\Concerns\HandlesOneTimeCodes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\StaffLoginRequest;
use App\Http\Requests\Auth\VerifyCodeRequest;
use App\Models\OneTimeCode;
use App\Models\User;
use App\SecurityEventType;
use App\Services\Auth\TrustedDevices;
use App\Services\Auth\TwoFactorChannels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Guides, consultants and administrators: email + password → two-factor code
 * (WhatsApp, or email while WhatsApp cannot really send: DEC-AUTH-009) → the
 * dashboard of their role.
 *
 * - An unknown email and a wrong password take the same path and the same answer,
 *   a hash check included (REQ-AUTH-25, REQ-AUTH-26).
 * - A device the member trusted after a full sign-in spares the code for 30 days, never
 *   the password (DEC-AUTH-004). There is no "remember me" cookie any more.
 * - The code limits and the escalating lock count per account (PND-AUTH-01).
 */
class StaffLoginController extends Controller
{
    use HandlesOneTimeCodes;

    /** A valid bcrypt hash of a random value, checked when no account matches. */
    private const DUMMY_HASH = '$2y$12$Nw8QeOq2wqC0cW7m5p8Yh.lqgk2iS5mT2xV0YzJm6b1Qx3c8n4tKa';

    public function create(): View
    {
        return view('auth.staff.login');
    }

    public function store(StaffLoginRequest $request): RedirectResponse|View
    {
        $throttleKey = $request->throttleKey();

        if ($seconds = $this->passwordLockedSeconds($throttleKey)) {
            return $this->lockedView($seconds, 'staff.login', 'staff');
        }

        $user = User::staff()->where('email', $request->validated('email'))->first();
        $passwordMatches = Hash::check((string) $request->validated('password'), $user?->password ?: self::DUMMY_HASH);

        if (! $user || ! $user->password || ! $passwordMatches) {
            RateLimiter::hit($throttleKey, (int) config('auth.one_time_codes.lockout_seconds'));
            $this->securityLog()->record(SecurityEventType::StaffPasswordFailed, $user, subject: (string) $request->validated('email'));

            if ($seconds = $this->passwordLockedSeconds($throttleKey)) {
                return $this->lockedView($seconds, 'staff.login', 'staff');
            }

            $left = RateLimiter::remaining($throttleKey, (int) config('auth.one_time_codes.max_attempts'));

            return back()->onlyInput('email', 'trust_device')->withErrors([
                'credentials' => 'البريد أو كلمة المرور غير صحيحة.'.($left <= 3 ? ' بقي لك '.self::arabicCount($left).' قبل الإيقاف المؤقت.' : ''),
            ]);
        }

        RateLimiter::clear($throttleKey);

        if ($user->status !== AccountStatus::Active) {
            return redirect()->route('staff.status')->with('account_status', $user->status->value);
        }

        if (app(TrustedDevices::class)->trusts($request, $user)) {
            $this->securityLog()->record(SecurityEventType::TrustUsed, $user);

            return $this->completeLogin($request, $user);
        }

        if (! $user->phone) {
            return back()->onlyInput('email')->withErrors([
                'credentials' => 'لا يوجد رقم جوال مرتبط بحسابك لإرسال رمز التحقق. تواصل مع الإدارة.',
            ]);
        }

        return $this->startCode($request, $user, $request->boolean('trust_device'));
    }

    public function show(Request $request): RedirectResponse|View
    {
        $user = $this->pendingUser($request, CodePurpose::TwoFactor);

        if (! $user) {
            return redirect()->route('staff.login');
        }

        $channel = $this->pendingChannel($request) ?? CodeChannel::WhatsApp;

        return view('auth.staff.verify', [
            'phone' => (string) $user->phone,
            'resendIn' => $this->limiter()->secondsUntilNextIssue($this->subject($user)),
            'channel' => $channel->value,
            'destination' => $channel === CodeChannel::Mail ? self::maskEmail((string) $user->email) : '',
        ]);
    }

    public function verify(VerifyCodeRequest $request): RedirectResponse|View
    {
        $user = $this->pendingUser($request, CodePurpose::TwoFactor);

        if (! $user) {
            return redirect()->route('staff.login');
        }

        if ($answer = $this->checkCode($user, CodePurpose::TwoFactor, $this->subject($user), (string) $request->validated('code'), 'staff.login', 'staff')) {
            return $answer;
        }

        // The account may have been suspended while the code was on its way.
        if (! $user->fresh()?->isActive()) {
            $request->session()->forget(self::PENDING_KEY);

            return redirect()->route('staff.login')->withErrors(['credentials' => self::SESSION_RESTART]);
        }

        return $this->completeLogin($request, $user, (bool) ($this->pending($request, CodePurpose::TwoFactor)['trust'] ?? false));
    }

    public function resend(Request $request): RedirectResponse|View
    {
        $user = $this->pendingUser($request, CodePurpose::TwoFactor);

        if (! $user) {
            return redirect()->route('staff.login');
        }

        // DEC-AUTH-009: a staff resend uses the channel kept for this code screen, never another one.
        $channel = $this->pendingChannel($request);

        if ($channel === null) {
            $request->session()->forget(self::PENDING_KEY);

            return redirect()->route('staff.login')->withErrors(['send' => self::SESSION_RESTART]);
        }

        if (! app(TwoFactorChannels::class)->isAvailable($channel)) {
            return redirect()->route('staff.verify')->withErrors(['send' => self::CHANNEL_UNAVAILABLE]);
        }

        if (! ($reservation = $this->reserveIssue($this->subject($user), CodePurpose::TwoFactor, $user, null))->allowed) {
            return $this->refusedIssue($reservation, 'staff.login', 'staff', 'send', 'staff.verify');
        }

        if (! $this->sendCode($user, CodePurpose::TwoFactor, $channel)) {
            return redirect()->route('staff.verify')->withErrors(['send' => $this->sendFailedMessage($channel)]);
        }

        return redirect()->route('staff.verify')->with('status', 'أرسلنا رمزاً جديداً.');
    }

    /**
     * "Pending review" or "suspended" screen, reached right after a correct password.
     */
    public function status(Request $request): RedirectResponse|View
    {
        $status = AccountStatus::tryFrom((string) $request->session()->get('account_status'));

        if (! in_array($status, [AccountStatus::Pending, AccountStatus::Suspended], true)) {
            return redirect()->route('staff.login');
        }

        return view('auth.staff.status', ['status' => $status]);
    }

    /**
     * Choose the channel (DEC-AUTH-009), reserve the code under the account's limits,
     * send it and go to the code screen.
     */
    private function startCode(StaffLoginRequest $request, User $user, bool $trustDevice): RedirectResponse|View
    {
        $channel = app(TwoFactorChannels::class)->choose();

        if ($channel === null) {
            $request->session()->forget(self::PENDING_KEY);
            Log::warning('Two-factor code: no channel is available (WhatsApp does not send to Meta and no real mailer is configured).');

            return back()->withInput($request->except('password'))->withErrors(['send' => self::NO_CHANNEL]);
        }

        $subject = $this->subject($user);
        $pending = $this->pending($request, CodePurpose::TwoFactor);
        $samePending = $pending && (int) ($pending['user_id'] ?? 0) === $user->id;

        // A second submit within the minute keeps the code already sent.
        if ($samePending && OneTimeCode::latestFor($user, CodePurpose::TwoFactor) && $this->limiter()->secondsUntilNextIssue($subject) > 0) {
            return redirect()->route('staff.verify');
        }

        if (! ($reservation = $this->reserveIssue($subject, CodePurpose::TwoFactor, $user, null))->allowed) {
            return $this->refusedIssue($reservation, 'staff.login', 'staff', 'credentials');
        }

        $request->session()->put(self::PENDING_KEY, [
            'user_id' => $user->id,
            'purpose' => CodePurpose::TwoFactor->value,
            'channel' => $channel->value,
            'trust' => $trustDevice,
        ]);

        if (! $this->sendCode($user, CodePurpose::TwoFactor, $channel)) {
            $request->session()->forget(self::PENDING_KEY);

            return back()->withInput($request->except('password'))->withErrors(['send' => $this->sendFailedMessage($channel)]);
        }

        return redirect()->route('staff.verify');
    }

    private function subject(User $user): string
    {
        return $this->limiter()->subjectFor(CodePurpose::TwoFactor, 'user:'.$user->id);
    }
}
