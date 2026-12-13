<?php

namespace App\Services\Auth;

use App\Models\SecurityEvent;
use App\Models\User;
use App\SecurityEventType;
use LogicException;
use SensitiveParameter;

/**
 * The minimal security log (DEC-AUTH-008). Nothing secret or identifying is written:
 * no code, password, token, session data or full phone number. A number or an email
 * becomes a keyed hash (to group events about the same subject) and, for a number,
 * its last two digits. The context takes fixed labels only.
 */
class SecurityLog
{
    /** Context keys allowed, each with a short label value. */
    private const CONTEXT_KEYS = ['purpose', 'reason', 'channel', 'status', 'level'];

    /**
     * @param  array<string, string|int>  $context
     */
    public function record(
        SecurityEventType $type,
        ?User $user = null,
        #[SensitiveParameter] ?string $phone = null,
        array $context = [],
        ?User $actor = null,
        #[SensitiveParameter] ?string $subject = null,
    ): void {
        foreach ($context as $key => $value) {
            if (! in_array($key, self::CONTEXT_KEYS, true) || ! (is_int($value) || (is_string($value) && preg_match('/^[a-z0-9_]{1,40}$/', $value)))) {
                throw new LogicException("The security log does not take \"{$key}\".");
            }
        }

        $identity = $phone ?? $subject;

        SecurityEvent::create([
            'type' => $type->value,
            'user_id' => $user?->getKey(),
            'actor_id' => $actor?->getKey(),
            'subject_hash' => $identity === null ? null : self::hash($identity),
            'phone_tail' => $phone === null ? null : substr($phone, -2),
            'context' => $context === [] ? null : $context,
            'created_at' => now(),
        ]);
    }

    /**
     * Keyed hash of a number, an email or another subject: equal inputs give equal
     * hashes, and the input cannot be read back without the application key.
     */
    public static function hash(#[SensitiveParameter] string $value): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($value)), (string) config('app.key'));
    }
}
