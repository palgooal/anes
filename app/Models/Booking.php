<?php

namespace App\Models;

use App\DeliveryMethod;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /** Explicit response projection is required; never serialize beneficiary data. */
    protected $visible = ['id', 'reference', 'status', 'starts_at', 'ends_at', 'hold_expires_at'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'hold_expires_at' => 'immutable_datetime', 'phone_verified_at' => 'immutable_datetime',
            'otp_expires_at' => 'immutable_datetime', 'otp_sent_at' => 'immutable_datetime',
            'otp_invalidated_at' => 'immutable_datetime', 'otp_consumed_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime', 'confirmation_attempted_at' => 'immutable_datetime',
            'duration_minutes' => 'integer', 'buffer_minutes' => 'integer',
            'age' => 'integer', 'otp_attempts' => 'integer', 'is_demo' => 'boolean',
            'delivery_method' => DeliveryMethod::class,
        ];
    }

    /** @param Builder<Booking> $query */
    #[Scope]
    protected function active(Builder $query, CarbonImmutable $now): void
    {
        $query->where(fn ($q) => $q->where('status', 'confirmed')->orWhere(
            fn ($held) => $held->where('status', 'held')->where('hold_expires_at', '>', $now),
        ));
    }
}
