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
    ) {}

    public static function allowed(): self
    {
        return new self(true);
    }

    public static function refused(string $refusal, int $seconds): self
    {
        return new self(false, $refusal, max(1, $seconds));
    }
}
