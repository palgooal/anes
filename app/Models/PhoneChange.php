<?php

namespace App\Models;

use App\PhoneChangeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A beneficiary's number change (DEC-AUTH-006, the minimal recovery): recorded by an
 * administrator, approved only after a reliable identity check by an administrator,
 * then completed when the beneficiary signs in with the new number and its code.
 * The number is never changed by the request or the approval alone.
 */
#[Fillable(['user_id', 'new_phone', 'status', 'requested_by', 'approved_by', 'approved_at', 'expires_at', 'completed_at', 'cancelled_at'])]
class PhoneChange extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PhoneChangeStatus::class,
            'approved_at' => 'datetime',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Pending or approved and not yet completed, cancelled or expired.
     *
     * @param  Builder<PhoneChange>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', PhoneChangeStatus::Pending)
            ->orWhere(fn (Builder $query) => $query->where('status', PhoneChangeStatus::Approved)->where('expires_at', '>', now())));
    }

    public function isUsable(): bool
    {
        return $this->status === PhoneChangeStatus::Approved && $this->expires_at?->isFuture();
    }
}
