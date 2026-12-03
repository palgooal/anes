<?php

namespace App\Models;

use App\SessionOutcome;
use Database\Factories\SessionResultFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One version of a session result (SR-1, SR-5). Written only by SessionResults and never
 * changed or deleted. The reason and the note are encrypted at rest and never serialized.
 */
class SessionResult extends Model
{
    /** @use HasFactory<SessionResultFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    /** Explicit projection: the reason and the note never leave through serialization. */
    protected $visible = ['id', 'booking_id', 'version', 'outcome', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'outcome' => SessionOutcome::class,
            'reason' => 'encrypted',
            'note' => 'encrypted',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Session result versions cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Session result versions cannot be deleted.'));
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
