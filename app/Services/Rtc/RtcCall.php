<?php

namespace App\Services\Rtc;

/**
 * The outcome of one media-server API call. It never carries a token or a secret: the error
 * is the server's short message, an HTTP status, or the class of a connection failure.
 */
final readonly class RtcCall
{
    /**
     * @param  array<string, mixed>|null  $json
     */
    public function __construct(
        public bool $ok,
        public int $status,
        public ?array $json,
        public ?string $error,
        public float $milliseconds,
    ) {}
}
