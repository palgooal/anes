<?php

namespace App\Models;

use App\CodePurpose;
use App\WhatsAppSendStatus;
use Database\Factories\OneTimeCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * A short numeric code sent on WhatsApp. Only its hash is stored.
 */
#[Fillable(['user_id', 'purpose', 'code', 'expires_at', 'consumed_at', 'failed_attempts', 'invalidated_at', 'invalidation_reason'])]
#[Hidden(['code'])]
class OneTimeCode extends Model
{
    /** @use HasFactory<OneTimeCodeFactory> */
    use HasFactory;

    /** invalidation_reason when the staff two-factor email could not be sent (DEC-AUTH-009). */
    public const MAIL_FAILED = 'mail_failed';

    /**
     * A bcrypt hash of a random value at the default cost (12, BCRYPT_ROUNDS in
     * .env.example), checked by rehearseWrongCode(). It matches no code.
     */
    /** @var array<int, string> */
    private static array $rehearsalHashes = [];

    private const REHEARSAL_HASH = '$2y$12$nyPU9nu.crY/w..50RtMRON9tWED/pYDd06aYL2m3pKPy4K8Z6Smi';

    /** invalidation_reason after five wrong tries (REQ-AUTH-07). */
    public const TOO_MANY_ATTEMPTS = 'too_many_attempts';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => CodePurpose::class,
            'code' => 'hashed',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Replace any earlier code for this purpose with a fresh one.
     *
     * @return array{0: self, 1: string} The stored code and its plain value.
     */
    public static function issue(User $user, CodePurpose $purpose): array
    {
        $length = (int) config('auth.one_time_codes.length');
        $plain = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        $user->oneTimeCodes()->where('purpose', $purpose)->delete();

        $oneTimeCode = $user->oneTimeCodes()->create([
            'purpose' => $purpose,
            'code' => $plain,
            'expires_at' => now()->addMinutes((int) config('auth.one_time_codes.expires_minutes')),
        ]);

        return [$oneTimeCode, $plain];
    }

    /**
     * Replace any earlier code for this purpose with a fresh one and return the plain code.
     */
    public static function issueFor(User $user, CodePurpose $purpose): string
    {
        return self::issue($user, $purpose)[1];
    }

    /**
     * The newest code for this purpose that can still be used: not used yet and not invalidated.
     */
    public static function latestFor(User $user, CodePurpose $purpose): ?self
    {
        return $user->oneTimeCodes()
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->latest('id')
            ->first();
    }

    /**
     * The newest code issued for this purpose, including one whose sending failed.
     * The resend interval is counted from it (REQ-WA-31).
     */
    public static function latestIssuedFor(User $user, CodePurpose $purpose): ?self
    {
        return $user->oneTimeCodes()
            ->where('purpose', $purpose)
            ->latest('id')
            ->first();
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isInvalidated(): bool
    {
        return $this->invalidated_at !== null;
    }

    public function matches(string $plain): bool
    {
        return ! $this->isInvalidated() && ! $this->isExpired() && Hash::check($plain, $this->code);
    }

    /**
     * Make the code unusable because its delivery failed or is uncertain (REQ-WA-27).
     */
    public function invalidate(WhatsAppSendStatus $reason): void
    {
        $this->invalidateBecause($reason->value);
    }

    /**
     * Make the code unusable for a reason that is not a WhatsApp send status, such as
     * MAIL_FAILED. The reason is a fixed label, never anything the code or a server said.
     */
    public function invalidateBecause(string $reason): void
    {
        $this->forceFill(['invalidated_at' => now(), 'invalidation_reason' => $reason])->save();
    }

    /**
     * Seconds left before the user may ask for another code.
     */
    public function secondsUntilResend(): int
    {
        $availableAt = $this->created_at->addSeconds((int) config('auth.one_time_codes.resend_after_seconds'));

        return max(0, (int) ceil(now()->diffInSeconds($availableAt, false)));
    }

    /**
     * Count one wrong try against this code (REQ-AUTH-07), in conditional UPDATEs that
     * parallel requests cannot both pass: the fifth wrong try kills the code, and only
     * the request whose write killed it is told so (it then counts the strike).
     *
     * @return array{left: int, killed: bool, usable: bool}
     */
    public function registerFailure(): array
    {
        $max = (int) config('auth.one_time_codes.max_attempts');
        $usable = fn () => static::query()->whereKey($this->getKey())->whereNull('consumed_at')->whereNull('invalidated_at');

        $usable()->where('failed_attempts', '<', $max)->increment('failed_attempts');

        $attempts = (int) static::query()->whereKey($this->getKey())->value('failed_attempts');
        $killed = $attempts >= $max
            && $usable()->update(['invalidated_at' => now(), 'invalidation_reason' => self::TOO_MANY_ATTEMPTS, 'updated_at' => now()]) === 1;

        $this->refresh();

        return [
            'left' => max(0, $max - $attempts),
            'killed' => $killed,
            'usable' => $this->invalidated_at === null && $this->consumed_at === null && ! $this->isExpired(),
        ];
    }

    /**
     * The work of checking a wrong code against a stored one, on no row (LIM-AUTH-01):
     * the same lookup, the same hash check and the same writes as latestFor(), matches()
     * and registerFailure(). The code screen of a number that was sent nothing runs it,
     * so a wrong code takes as long there as for a registered number. It accepts
     * nothing and changes nothing.
     */
    public static function rehearseWrongCode(#[SensitiveParameter] string $plain): void
    {
        $none = fn () => static::query()->whereKey(0);

        $none()->where('purpose', CodePurpose::Login)->whereNull('consumed_at')->whereNull('invalidated_at')->latest('id')->first();
        Hash::check($plain, self::rehearsalHash());
        $none()->whereNull('consumed_at')->whereNull('invalidated_at')->where('failed_attempts', '<', (int) config('auth.one_time_codes.max_attempts'))->increment('failed_attempts');
        $none()->value('failed_attempts');
        $none()->first();
    }

    /**
     * A hash at the cost the stored codes are made with: the constant at the default
     * cost, otherwise one made once per process for the configured cost.
     */
    private static function rehearsalHash(): string
    {
        $rounds = (int) config('hashing.bcrypt.rounds', 12);

        if ($rounds === 12) {
            return self::REHEARSAL_HASH;
        }

        return self::$rehearsalHashes[$rounds] ??= Hash::make(bin2hex(random_bytes(24)));
    }

    /**
     * Use the code, in one conditional UPDATE (PH-WA-8.5): only while it is still not
     * used, not invalidated and not expired in the database itself. A code invalidated
     * meanwhile, by a failed delivery from the webhook (REQ-WA-32), or used by a
     * parallel request, is refused (REQ-WA-29). Returns whether this request used it.
     */
    public function consumeIfUsable(): bool
    {
        $now = now();

        $used = static::query()
            ->whereKey($this->getKey())
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->where('expires_at', '>', $now)
            ->update(['consumed_at' => $now, 'updated_at' => $now]) === 1;

        if ($used) {
            $this->forceFill(['consumed_at' => $now, 'updated_at' => $now])->syncOriginal();
        }

        return $used;
    }
}
