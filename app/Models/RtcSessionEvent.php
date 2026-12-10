<?php

namespace App\Models;

use Database\Factories\RtcSessionEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of the append-only technical meeting log (ANIS-RTC-005-DATABASE 3.3). detail
 * holds allow-listed keys only (D-06-C06).
 */
class RtcSessionEvent extends Model
{
    /** @use HasFactory<RtcSessionEventFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'detail' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<BookingRtcSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(BookingRtcSession::class, 'booking_rtc_session_id');
    }
}
