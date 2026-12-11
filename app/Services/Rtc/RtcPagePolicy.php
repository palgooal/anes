<?php

namespace App\Services\Rtc;

/**
 * The security headers of the meeting page (R1; RTC-07 F1; Contracts 3.2A, "Limit"). The exchange
 * code and the nonce live in the page's memory, so the page allows scripts from its own origin with
 * the per-response nonce only, connects only to its own origin and the signalling host, and cannot
 * be framed. It is a layer of defence, not a guarantee against script injection (owner, 2026-12-11).
 * Camera and microphone are allowed to this origin only; screen capture is not (D-11).
 */
class RtcPagePolicy
{
    public function __construct(private RtcHosts $hosts) {}

    /**
     * @return array<string, string>
     */
    public function headers(string $nonce): array
    {
        $signalling = $this->hosts->configured() ? ' https://'.$this->hosts->rtc().' wss://'.$this->hosts->rtc() : '';

        return [
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' https://fonts.googleapis.com",
                'font-src https://fonts.gstatic.com',
                "img-src 'self' data: blob:",
                "media-src 'self' blob: mediastream:",
                "connect-src 'self'".$signalling,
                "object-src 'none'",
                "base-uri 'none'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]),
            'Permissions-Policy' => 'camera=(self), microphone=(self), display-capture=(), geolocation=()',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
