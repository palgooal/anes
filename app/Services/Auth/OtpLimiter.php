<?php

namespace App\Services\Auth;

use App\CodePurpose;
use App\Models\OtpGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Issue limits and the escalating lock of the sign-in codes (DEC-AUTH-002, DEC-AUTH-003,
 * PND-AUTH-01), per subject: a normalized phone number or a staff account, for one
 * purpose. Each purpose counts apart (REQ-AUTH-41), and booking codes keep their own
 * limits entirely. The IP limits on the routes stay in place (REQ-AUTH-16).
 *
 * Every decision is taken under a row lock on the subject's guard, so parallel requests
 * cannot both pass a limit. No external call is made while the lock is held: the code
 * is issued and sent after the reservation commits.
 */
class OtpLimiter
{
    private const ISSUE = 'issue';

    private const STRIKE = 'strike';

    /**
     * The guard subject: a keyed hash of the purpose and the identity (a phone number,
     * or "user:<id>" for a staff account), never the identity itself.
     */
    public function subjectFor(CodePurpose $purpose, #[SensitiveParameter] string $identity): string
    {
        return SecurityLog::hash($purpose->value.'|'.$identity);
    }

    /**
     * Reserve one code issue: refused while locked, within a minute of the last issue
     * (first send included, REQ-AUTH-13), or after the daily limit (REQ-AUTH-12). A
     * granted reservation counts at once, whether or not the message then reaches Meta.
     */
    public function reserve(string $subject): OtpReservation
    {
        return $this->locked($subject, function (OtpGuard $guard, CarbonImmutable $now): OtpReservation {
            if ($guard->locked_until?->isAfter($now)) {
                return OtpReservation::refused(OtpReservation::LOCKED, (int) ceil($now->diffInSeconds($guard->locked_until)));
            }

            $lastIssue = $this->events($guard, self::ISSUE)->max('created_at');
            $interval = (int) config('auth.one_time_codes.resend_after_seconds');

            if ($lastIssue !== null) {
                $wait = $interval - (int) CarbonImmutable::parse($lastIssue)->diffInSeconds($now);

                if ($wait > 0) {
                    return OtpReservation::refused(OtpReservation::TOO_SOON, $wait);
                }
            }

            $windowStart = $now->subHours((int) config('auth.one_time_codes.window_hours'));
            $issued = $this->events($guard, self::ISSUE)->where('created_at', '>', $windowStart);

            if ($issued->count() >= (int) config('auth.one_time_codes.daily_limit')) {
                $oldest = CarbonImmutable::parse($issued->min('created_at'));

                return OtpReservation::refused(OtpReservation::DAILY_LIMIT, (int) ceil($now->diffInSeconds($oldest->addHours((int) config('auth.one_time_codes.window_hours')))));
            }

            return OtpReservation::allowed($this->addEvent($guard, self::ISSUE, $now));
        });
    }

    /**
     * Whether this reservation is still the subject's latest one and young enough to be
     * sent (LIM-AUTH-01): a send deferred after the response never goes out for a
     * request that a newer one replaced, or that waited too long.
     */
    public function isCurrent(string $subject, OtpReservation $reservation): bool
    {
        $guard = OtpGuard::where('subject', $subject)->first();

        if (! $guard || $reservation->eventId === null) {
            return false;
        }

        $latest = $this->events($guard, self::ISSUE)->orderByDesc('id')->first(['id', 'created_at']);

        return $latest !== null
            && (int) $latest->id === $reservation->eventId
            && CarbonImmutable::parse($latest->created_at)->diffInSeconds(now()) <= (int) config('auth.one_time_codes.deferred_send_max_seconds');
    }

    /**
     * Seconds before another code may be issued (0 = now), without reserving one.
     */
    public function secondsUntilNextIssue(string $subject): int
    {
        $guard = OtpGuard::where('subject', $subject)->first();

        if (! $guard) {
            return 0;
        }

        $lastIssue = $this->events($guard, self::ISSUE)->max('created_at');

        if ($lastIssue === null) {
            return 0;
        }

        return max(0, (int) config('auth.one_time_codes.resend_after_seconds') - (int) CarbonImmutable::parse($lastIssue)->diffInSeconds(now()));
    }

    /**
     * Seconds the subject is still locked for (0 = not locked).
     */
    public function lockedSeconds(string $subject): int
    {
        $lockedUntil = OtpGuard::where('subject', $subject)->value('locked_until');

        if ($lockedUntil === null) {
            return 0;
        }

        $until = CarbonImmutable::parse($lockedUntil);

        return $until->isFuture() ? max(1, (int) ceil(now()->diffInSeconds($until))) : 0;
    }

    /**
     * A wrong code: the failure clock moves, which keeps the lock level from resetting.
     */
    public function wrongAttempt(string $subject): void
    {
        $this->locked($subject, function (OtpGuard $guard, CarbonImmutable $now): void {
            $this->forgetOldFailures($guard, $now);
            $guard->forceFill(['last_failure_at' => $now])->save();
        });
    }

    /**
     * A code killed after five wrong tries. The third within 24 hours locks the subject
     * for the next step: 15 minutes, one hour, then 24 hours. Returns the lock in seconds
     * (0 when not locked).
     */
    public function strike(string $subject): int
    {
        return $this->locked($subject, function (OtpGuard $guard, CarbonImmutable $now): int {
            $this->forgetOldFailures($guard, $now);
            $this->addEvent($guard, self::STRIKE, $now);

            $windowStart = $now->subHours((int) config('auth.one_time_codes.window_hours'));
            $strikes = $this->events($guard, self::STRIKE)->where('created_at', '>', $windowStart)->count();

            $guard->last_failure_at = $now;

            if ($strikes < (int) config('auth.one_time_codes.strikes_to_lock')) {
                $guard->save();

                return 0;
            }

            /** @var list<int> $steps */
            $steps = array_values((array) config('auth.one_time_codes.lock_minutes'));
            $level = min($guard->level + 1, count($steps));
            $lockedUntil = $now->addMinutes($steps[$level - 1]);

            // The strikes that led to this lock are spent: the next lock needs three new ones.
            $this->events($guard, self::STRIKE)->delete();
            $guard->forceFill(['level' => $level, 'locked_until' => $lockedUntil])->save();

            return (int) $now->diffInSeconds($lockedUntil);
        });
    }

    /**
     * A successful sign-in starts over: no lock, no level, no strikes counted.
     */
    public function succeeded(string $subject): void
    {
        $this->locked($subject, function (OtpGuard $guard, CarbonImmutable $now): void {
            $this->events($guard, self::STRIKE)->delete();
            $guard->forceFill(['level' => 0, 'locked_until' => null, 'last_failure_at' => null])->save();
        });
    }

    /**
     * Remove events that no rule reads any more (older than twice the window).
     */
    public function prune(): int
    {
        return DB::table('otp_guard_events')
            ->where('created_at', '<', now()->subHours(2 * (int) config('auth.one_time_codes.window_hours')))
            ->delete();
    }

    /**
     * 24 hours without any failure: the lock level and the strikes start over.
     */
    private function forgetOldFailures(OtpGuard $guard, CarbonImmutable $now): void
    {
        $quietSince = $now->subHours((int) config('auth.one_time_codes.window_hours'));

        if ($guard->last_failure_at !== null && $guard->last_failure_at->isBefore($quietSince)) {
            $guard->level = 0;
            $this->events($guard, self::STRIKE)->delete();
        }
    }

    /**
     * Run $callback with the subject's guard locked for update, inside one transaction.
     *
     * @template T
     *
     * @param  callable(OtpGuard, CarbonImmutable): T  $callback
     * @return T
     */
    private function locked(string $subject, callable $callback): mixed
    {
        $now = CarbonImmutable::now();

        OtpGuard::query()->insertOrIgnore([
            'subject' => $subject,
            'level' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::transaction(function () use ($subject, $callback) {
            $guard = OtpGuard::where('subject', $subject)->lockForUpdate()->firstOrFail();

            return $callback($guard, CarbonImmutable::now());
        });
    }

    private function events(OtpGuard $guard, string $kind): Builder
    {
        return DB::table('otp_guard_events')->where('otp_guard_id', $guard->getKey())->where('kind', $kind);
    }

    private function addEvent(OtpGuard $guard, string $kind, CarbonImmutable $now): int
    {
        return DB::table('otp_guard_events')->insertGetId([
            'otp_guard_id' => $guard->getKey(),
            'kind' => $kind,
            'created_at' => $now,
        ]);
    }
}
