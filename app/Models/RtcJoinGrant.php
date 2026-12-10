<?php

namespace App\Models;

use Database\Factories\RtcJoinGrantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One issued join credential (ANIS-RTC-005-DATABASE 3.2). Only hashes are stored, never a
 * token, raw join id or cookie value (D-06-C05).
 */
class RtcJoinGrant extends Model
{
    /** @use HasFactory<RtcJoinGrantFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $guarded = ['*'];

    /** Explicit projection: the hashes never leave through serialization. */
    protected $visible = ['id', 'booking_rtc_session_id', 'role', 'issued_at', 'activated_at', 'revoked_at', 'revoke_reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime', 'connect_by' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<BookingRtcSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(BookingRtcSession::class, 'booking_rtc_session_id');
    }
}
