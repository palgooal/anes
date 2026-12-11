<?php

namespace App\Models;

use Database\Factories\BookingRtcSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One meeting generation of a booking (ANIS-RTC-005-DATABASE 3.1). The existence of any row
 * for a booking is its channel pin (N-02). Rows are never deleted while the booking exists.
 */
class BookingRtcSession extends Model
{
    /** @use HasFactory<BookingRtcSessionFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    /** Explicit projection: identities and the room name never leave through serialization. */
    protected $visible = ['id', 'booking_id', 'generation', 'mode', 'status', 'effective_ends_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'generation' => 'integer', 'active_booking_id' => 'integer', 'extended_seconds' => 'integer', 'deadline_seq' => 'integer',
            'scheduled_ends_at' => 'immutable_datetime', 'effective_ends_at' => 'immutable_datetime',
            'extended_at' => 'immutable_datetime', 'room_created_at' => 'immutable_datetime',
            'end_claimed_at' => 'immutable_datetime', 'end_verified_at' => 'immutable_datetime',
            'capacity_released_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return HasMany<RtcJoinGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(RtcJoinGrant::class);
    }

    /** The media server's room name: room_name and the generation, as the deadline agent checks it (RTC-DEC-17). */
    public function mediaRoom(): string
    {
        return $this->room_name.'-g'.$this->generation;
    }
}
