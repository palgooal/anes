<?php

namespace App\Models;

use App\Services\Booking\MeetingLinkFailure;
use App\Services\Catalog\OperationalFailure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

/**
 * The current meeting link of a remote booking (LNK-1). Written only by BookingAdmin. The
 * link is encrypted at rest and never serialized, audited or logged (LNK-6).
 */
class BookingMeetingLink extends Model
{
    public const MAX_LENGTH = 2048;

    protected $guarded = ['*'];

    /** Explicit projection: the link never leaves through serialization. */
    protected $visible = ['id', 'booking_id', 'updated_at'];

    /** Whether the decryption failure of this row was already logged (review finding L-1). */
    private bool $unreadableLogged = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'url' => 'encrypted',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * The link as it will be stored, or null when it is not a safe https link (LNK-3):
     * printable ASCII only, no credentials, a host name with a dot (no IP address), and
     * nothing is fetched or resolved.
     */
    public static function normalize(#[SensitiveParameter] mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $url = trim($value);
        if ($url === '' || strlen($url) > self::MAX_LENGTH || ! preg_match('/^[\x21-\x7E]+$/D', $url)
            || preg_match('/["<>\\\\^`{|}]/', $url) || ! preg_match('#^https://([^/?\#]+)(?:[/?\#]|$)#i', $url, $match)) {
            return null;
        }
        $authority = $match[1];
        $parts = parse_url($url);
        if (str_contains($authority, '@') || $parts === false || isset($parts['user']) || isset($parts['pass'])
            || strtolower($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])) {
            return null;
        }
        $host = strtolower($parts['host']);
        if (! str_contains($host, '.') || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return 'https://'.substr($url, 8);
    }

    /**
     * The stored link, or null when it can no longer be decrypted (review finding L-1), for
     * instance after APP_KEY changed. Only that failure is caught. It is logged once, without
     * the link, its ciphertext or the key, and nothing is deleted or replaced: the
     * administrator re-enters or removes the link.
     *
     * Any other failure inside decryption (review finding L3-FU-01) is replaced here by a
     * MeetingLinkFailure for operation meeting_link.read, built in this frame, which takes no
     * arguments: the original, whose trace held the stored ciphertext as an argument of the
     * framework frames, is not chained, and its message and arguments are not copied. Nothing
     * is logged or changed here; the request ends as a server error.
     */
    public function readableUrl(): ?string
    {
        try {
            return $this->url;
        } catch (DecryptException) {
            if (! $this->unreadableLogged) {
                $this->unreadableLogged = true;
                Log::warning('Meeting link: the stored link could not be decrypted.', ['link_id' => $this->getKey(), 'booking_id' => $this->booking_id]);
            }

            return null;
        } catch (Throwable $failure) {
            $linkId = $this->getKey();

            throw new MeetingLinkFailure(MeetingLinkFailure::READ, (int) $this->booking_id, $linkId === null ? null : (int) $linkId, $failure::class, OperationalFailure::context($failure)['thrown_at']);
        }
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
