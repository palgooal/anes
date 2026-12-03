<?php

namespace App\Models;

use App\SessionOutcome;
use Database\Factories\SessionResultReviewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A provider's correction request or a review the administrator opened (SR-5, SR-6).
 * Written only by SessionResults; it is decided once and never deleted. Every text is
 * encrypted at rest and never serialized.
 */
class SessionResultReview extends Model
{
    /** @use HasFactory<SessionResultReviewFactory> */
    use HasFactory;

    public const KIND_CORRECTION = 'correction';

    public const KIND_REVIEW = 'review';

    protected $guarded = ['*'];

    protected $visible = ['id', 'booking_id', 'kind', 'base_version', 'status', 'created_at', 'decided_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_version' => 'integer',
            'opening_reason' => 'encrypted',
            'proposed_outcome' => SessionOutcome::class,
            'proposed_reason' => 'encrypted',
            'proposed_note' => 'encrypted',
            'proposed_at' => 'immutable_datetime',
            'decision_reason' => 'encrypted',
            'decided_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Session result reviews cannot be deleted.'));
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function hasProposal(): bool
    {
        return $this->proposed_outcome !== null;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'open' => $this->hasProposal() ? 'بانتظار قرار الإدارة' : 'مراجعة مفتوحة بانتظار تصحيح المرشد',
            'approved' => 'اعتُمد التصحيح',
            'rejected' => 'رُفض التصحيح',
            default => 'أُغلقت المراجعة دون تغيير',
        };
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
