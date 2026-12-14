<?php

namespace App\Services\Auth;

/**
 * The answer to "may a code be issued now?" (OtpLimiter::reserve).
 */
final readonly class OtpReservation
{
    public const LOCKED = 'locked';

    public const TOO_SOON = 'too_soon';

    public const DAILY_LIMIT = 'daily_limit';

    private function __construct(
        public bool $allowed,
        public ?string $refusal = null,
        public int $seconds = 0,
        public ?int $eventId = null,
    ) {}

    /**
     * @param  int  $eventId  The issue event that counts this code against the limits.
     */
    public static function allowed(int $eventId): self
    {
        return new self(true, eventId: $eventId);
    }

    public static function refused(string $refusal, int $seconds): self
    {
        return new self(false, $refusal, max(1, $seconds));
    }
}
