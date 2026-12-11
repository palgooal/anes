<?php

namespace App\Services\Rtc;

use LogicException;
use SensitiveParameter;

/**
 * The secrets of a join grant (DATABASE 3.2, CT-01). Raw values leave ANIS once, in the response
 * that creates them; only hashes are stored (D-06-C05, CT-01-C06).
 */
class RtcGrantSecrets
{
    /** A random value of 256 bits, base64url without padding: 43 characters (CT-01-C01). */
    public static function random(): string
    {
        return LiveKitProvider::base64Url(random_bytes(32));
    }

    public static function isRandom(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $value) === 1;
    }

    /** Lookup hash of a join id or of an admission cookie. */
    public static function hash(#[SensitiveParameter] string $value): string
    {
        return hash('sha256', $value);
    }

    /** Keyed hash of the Laravel session id: binds a grant to one browser (DATABASE 3.2). */
    public static function sessionHash(#[SensitiveParameter] string $sessionId): string
    {
        return hash_hmac('sha256', 'rtc-session|'.$sessionId, self::key());
    }

    /**
     * What the grant stores until the exchange (CT-01-C04, C-06): a keyed hash over the exchange
     * code, the browser's proof hash, the generation, the identity and the browser session hash.
     * A value that differs in any of them gives another hash, so the exchange proves all of them
     * at once. The admission cookie hash is an unkeyed SHA-256, so the two can never be confused.
     */
    public static function exchangeHash(#[SensitiveParameter] string $code, string $proofHash, int $generationId, string $identity, string $sessionHash): string
    {
        return hash_hmac('sha256', implode('|', ['rtc-exchange', $code, $proofHash, $generationId, $identity, $sessionHash]), self::key());
    }

    private static function key(): string
    {
        $key = config('app.key');
        if (! is_string($key) || strlen($key) < 32) {
            throw new LogicException('The application key is missing.');
        }

        return $key;
    }
}
