<?php

namespace App\Http\Controllers\Auth;

use App\CodePurpose;
use App\Http\Controllers\Auth\Concerns\HandlesOneTimeCodes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PhoneLoginRequest;
use App\Http\Requests\Auth\VerifyCodeRequest;
use App\Models\PhoneChange;
use App\Models\User;
use App\Services\Auth\PhoneChanges;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use SensitiveParameter;

/**
 * Patients and companions: phone number → WhatsApp code → their page.
 * The account type (patient or companion) comes from the number itself.
 *
 * The answer never tells whether a number is registered or active (DEC-AUTH-005,
 * REQ-AUTH-24, PND-AUTH-07): every valid number goes to the same code screen, under
 * the same limits; only a registered, active beneficiary is really sent a code. The
 * screen of a number that receives none counts wrong codes like a real one.
 *
 * A number whose change an administrator approved (DEC-AUTH-006) also gets a code; a
 * correct code completes the change before signing in.
 */
class BeneficiaryLoginController extends Controller
{
    use HandlesOneTimeCodes;

    public function create(): View
    {
        return view('auth.beneficiary.phone');
    }

    public function store(PhoneLoginRequest $request): RedirectResponse|View
    {
        $phone = (string) $request->validated('phone');
        $pending = $this->loginPending($request);

        // A second submit of the same number within the minute: back to its code screen.
        if ($pending && ($pending['phone'] ?? null) === $phone && $this->limiter()->secondsUntilNextIssue($this->subject($phone)) > 0) {
            return redirect()->route('login.verify');
        }

        return $this->issue($request, $phone, 'login');
    }

    public function show(Request $request): RedirectResponse|View
    {
        $pending = $this->loginPending($request);

        if (! $pending) {
            return redirect()->route('login');
        }

        return view('auth.beneficiary.verify', [
            'phone' => (string) $pending['phone'],
            'resendIn' => $this->limiter()->secondsUntilNextIssue($this->subject((string) $pending['phone'])),
        ]);
    }

    public function verify(VerifyCodeRequest $request): RedirectResponse|View
    {
        $pending = $this->loginPending($request);

        if (! $pending) {
            return redirect()->route('login');
        }

        $phone = (string) $pending['phone'];
        $subject = $this->subject($phone);
        $code = (string) $request->validated('code');
        $user = isset($pending['user_id']) ? User::find($pending['user_id']) : null;

        if (! $user) {
            return $this->checkUnsentCode($request, $pending, $subject, $phone);
        }

        if ($answer = $this->checkCode($user, CodePurpose::Login, $subject, $code, 'login', 'beneficiary', $phone)) {
            return $answer;
        }

        if (isset($pending['change_id'])) {
            $user = app(PhoneChanges::class)->complete((int) $pending['change_id'], $user, $phone);

            if (! $user) {
                $request->session()->forget(self::PENDING_KEY);

                return redirect()->route('login')->withErrors(['phone' => self::SESSION_RESTART]);
            }
        } elseif (! $user->isActive() || $user->phone !== $phone) {
            $request->session()->forget(self::PENDING_KEY);

            return redirect()->route('login')->withErrors(['phone' => self::SESSION_RESTART]);
        }

        return $this->completeLogin($request, $user);
    }

    public function resend(Request $request): RedirectResponse|View
    {
        $pending = $this->loginPending($request);

        if (! $pending) {
            return redirect()->route('login');
        }

        return $this->issue($request, (string) $pending['phone'], 'login.verify', resend: true);
    }

    /**
     * Reserve a code for the number and, when it belongs to an active beneficiary (or an
     * approved new number), send it. Every number then sees the same code screen.
     */
    private function issue(Request $request, #[SensitiveParameter] string $phone, string $errorRoute, bool $resend = false): RedirectResponse|View
    {
        $subject = $this->subject($phone);
        [$user, $change] = $this->recipient($phone);

        if ($refusal = $this->reserveIssue($subject, CodePurpose::Login, $user, $phone)) {
            return $this->refusedIssue($refusal, 'login', 'beneficiary', $resend ? 'send' : 'phone', $resend ? 'login.verify' : null);
        }

        $pending = ['purpose' => CodePurpose::Login->value, 'phone' => $phone, 'user_id' => $user?->id];

        if ($change) {
            $pending['change_id'] = $change->id;
        }

        if (! $user) {
            $pending['unsent'] = ['attempts' => 0, 'expires_at' => now()->addMinutes((int) config('auth.one_time_codes.expires_minutes'))->getTimestamp()];
        }

        $request->session()->put(self::PENDING_KEY, $pending);

        // A failed send changes nothing on screen (REQ-AUTH-24): the code was invalidated,
        // the failure is logged, and the screen invites a new request after a minute.
        if ($user) {
            $this->sendCode($user, CodePurpose::Login, toPhone: $change ? $phone : null);
        }

        return redirect()->route('login.verify')->with('status', $resend ? 'إن كان الرقم مسجّلاً ومفعّلاً لدينا، سيصلك رمز جديد.' : null);
    }

    /**
     * Who really receives a code for this number: an active beneficiary with this number,
     * or the beneficiary of an approved, unexpired change to this number. Anyone else
     * (unknown, suspended, a staff number) receives nothing.
     *
     * @return array{0: ?User, 1: ?PhoneChange}
     */
    private function recipient(#[SensitiveParameter] string $phone): array
    {
        $user = User::where('phone', $phone)->first();

        if ($user) {
            return [$user->role->isBeneficiary() && $user->isActive() ? $user : null, null];
        }

        $change = PhoneChange::open()->where('new_phone', $phone)->latest('id')->first();

        if ($change && $change->isUsable() && $change->user?->isActive() && in_array($change->user->role, UserRole::beneficiaries(), true)) {
            return [$change->user, $change];
        }

        return [null, null];
    }

    /**
     * The code screen of a number that was sent nothing: wrong codes count exactly as
     * they do for a real code (five tries, then it is dead, then a strike).
     *
     * @param  array<string, mixed>  $pending
     */
    private function checkUnsentCode(Request $request, array $pending, string $subject, #[SensitiveParameter] string $phone): RedirectResponse|View
    {
        if ($seconds = $this->limiter()->lockedSeconds($subject)) {
            return $this->lockedView($seconds, 'login', 'beneficiary');
        }

        $unsent = (array) ($pending['unsent'] ?? []);
        $max = (int) config('auth.one_time_codes.max_attempts');
        $attempts = (int) ($unsent['attempts'] ?? $max);
        $expired = (int) ($unsent['expires_at'] ?? 0) <= now()->getTimestamp();

        if ($attempts >= $max || $expired) {
            $this->limiter()->wrongAttempt($subject);

            return back()->withErrors(['code' => self::CODE_DEAD]);
        }

        $attempts++;
        $request->session()->put(self::PENDING_KEY.'.unsent.attempts', $attempts);

        return $this->wrongCodeAnswer($max - $attempts, $attempts >= $max, $attempts < $max, $subject, CodePurpose::Login, null, $phone, 'login', 'beneficiary');
    }

    /**
     * The pending beneficiary code screen. A session from before the unified flow (no
     * number kept) is treated as none: the beneficiary simply starts again.
     *
     * @return array<string, mixed>|null
     */
    private function loginPending(Request $request): ?array
    {
        $pending = $this->pending($request, CodePurpose::Login);

        return is_string($pending['phone'] ?? null) ? $pending : null;
    }

    private function subject(#[SensitiveParameter] string $phone): string
    {
        return $this->limiter()->subjectFor(CodePurpose::Login, $phone);
    }
}
