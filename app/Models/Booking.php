<?php

namespace App\Models;

use App\AccountStatus;
use App\DeliveryMethod;
use App\Services\Availability\BusinessTime;
use App\SessionOutcome;
use App\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /** Explicit response projection is required; never serialize beneficiary data. */
    protected $visible = ['id', 'reference', 'status', 'starts_at', 'ends_at', 'hold_expires_at'];

    /**
     * In memory only, set by BookingService::occupancy(): the end of the capacity this booking
     * holds, later than ends_at while its extended meeting is unreleased (ANIS-RTC-005-DATABASE
     * 6.1). Not an attribute: it is never saved, and ends_at is never changed.
     */
    public ?CarbonImmutable $busyUntil = null;

    /** The capacity end without buffer: busyUntil when occupancy() set it, otherwise ends_at. */
    public function busyUntil(): CarbonImmutable
    {
        return $this->busyUntil ?? $this->ends_at;
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'hold_expires_at' => 'immutable_datetime', 'phone_verified_at' => 'immutable_datetime',
            'otp_expires_at' => 'immutable_datetime', 'otp_sent_at' => 'immutable_datetime',
            'otp_invalidated_at' => 'immutable_datetime', 'otp_consumed_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime', 'confirmation_attempted_at' => 'immutable_datetime',
            'assigned_at' => 'immutable_datetime', 'rescheduled_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime',
            'duration_minutes' => 'integer', 'buffer_minutes' => 'integer',
            'age' => 'integer', 'otp_attempts' => 'integer', 'is_demo' => 'boolean',
            'delivery_method' => DeliveryMethod::class,
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Who holds the capacity; the assigned provider only when assigned_at is set.
     *
     * @return BelongsTo<ServiceProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'reserved_provider_id');
    }

    /**
     * The current version of the session result (SR-2): separate from the booking's status.
     *
     * @return HasOne<SessionResult, $this>
     */
    public function currentResult(): HasOne
    {
        return $this->hasOne(SessionResult::class)->ofMany('version', 'max');
    }

    /**
     * The current meeting link (LNK-1). Only BookingAdmin writes it.
     *
     * @return HasOne<BookingMeetingLink, $this>
     */
    public function meetingLink(): HasOne
    {
        return $this->hasOne(BookingMeetingLink::class);
    }

    /**
     * The booking's latest meeting generation, or none for a booking pinned to the external link
     * (N-02). Read for the meeting's display end (F-02).
     *
     * @return HasOne<BookingRtcSession, $this>
     */
    public function latestRtcSession(): HasOne
    {
        return $this->hasOne(BookingRtcSession::class)->latestOfMany('generation');
    }

    /**
     * When the meeting ends for the people who attend it (F-02; ANIS-RTC-005 11, N-04-C10): the
     * effective end of a meeting switched to the external link after an accepted extension, as long
     * as the booking keeps the time that meeting was planned for; otherwise ends_at. Display only:
     * ends_at is never changed, and capacity follows its own rule (DATABASE 6.5). Eager-load
     * latestRtcSession for lists.
     */
    public function meetingEndsAt(): CarbonImmutable
    {
        $generation = $this->latestRtcSession;
        if ($generation !== null && $generation->end_reason === 'switched_to_link' && $generation->scheduled_ends_at->equalTo($this->ends_at)) {
            return $this->ends_at->max($generation->effective_ends_at);
        }

        return $this->ends_at;
    }

    /**
     * Whether this booking may carry a meeting link now (LNK-2, owner control 3): confirmed,
     * remote and its meeting not over (meetingEndsAt). Administrative closure and cancellation end it.
     */
    public function acceptsMeetingLink(): bool
    {
        return $this->status === 'confirmed' && $this->delivery_method === DeliveryMethod::Remote
            && $this->meetingEndsAt() > CarbonImmutable::now('UTC');
    }

    /**
     * The link a provider or a beneficiary may open, or null. The caller has already
     * limited the bookings to the viewer's own. Expects meetingLink loaded. A link that can
     * no longer be decrypted is not shown (review finding L-1).
     */
    public function joinUrl(): ?string
    {
        return $this->acceptsMeetingLink() ? $this->meetingLink?->readableUrl() : null;
    }

    /** @return HasOne<SessionResultReview, $this> */
    public function openReview(): HasOne
    {
        return $this->hasOne(SessionResultReview::class)->where('status', 'open');
    }

    /**
     * What the beneficiary sees (SR-7): never a reason, a note or a correction. A result is
     * never inferred from the booking's status or from the time (SCOPE-6.6). Expects
     * currentResult and openReview loaded.
     */
    public function beneficiaryStatusLabel(): string
    {
        if ($this->status === 'cancelled') {
            return 'ملغى';
        }
        if ($this->starts_at > CarbonImmutable::now('UTC')) {
            return 'موعد مؤكد';
        }
        if ($this->openReview?->kind === SessionResultReview::KIND_REVIEW) {
            return 'قيد المراجعة';
        }

        return $this->currentResult?->outcome->label() ?? 'بانتظار التوثيق';
    }

    /**
     * The booking's closure and the session result disagree (SR-2, SCOPE-6.7): flagged for
     * review, never synchronised. Expects currentResult loaded.
     */
    public function resultConflicts(): bool
    {
        $outcome = $this->currentResult?->outcome;

        return $outcome !== null && (($this->status === 'completed' && $outcome !== SessionOutcome::Completed)
            || ($this->status === 'no_show' && $outcome === SessionOutcome::Completed));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'held' => 'حجز مؤقت', 'confirmed' => 'مؤكد', 'cancelled' => 'ملغى',
            'completed' => 'اكتملت الجلسة', 'no_show' => 'لم يحضر', default => 'منتهٍ',
        };
    }

    public function localDate(): string
    {
        return app(BusinessTime::class)->localDate($this->starts_at);
    }

    public function localTime(): string
    {
        return app(BusinessTime::class)->localTime($this->starts_at);
    }

    /** One reminder, unless the slot was chosen less than 24 hours before it (DEC-BOOKING-022 and 023). */
    public function needsReminder(): bool
    {
        $chosen = $this->rescheduled_at ?? $this->confirmed_at;

        return $this->status === 'confirmed' && $chosen !== null
            && $this->starts_at > CarbonImmutable::now('UTC') && $this->starts_at >= $chosen->addDay();
    }

    /** Whether the service still accepts this booking's method: without it only cancelling is possible. */
    public function serviceAccepts(): bool
    {
        return $this->service->is_active && $this->service->{'supports_'.$this->delivery_method->value} && $this->delivery_method->isEnabled();
    }

    /**
     * Whether the administration may message this beneficiary from the current mode: a
     * demo booking in demo mode and a listed number only, a real one never from demo mode.
     */
    public function allowsMessages(): bool
    {
        $demoMode = config('anis_booking.mode') === 'demo';

        return $this->is_demo
            ? $demoMode && in_array($this->phone, config('anis_booking.demo_phones', []), true)
            : ! $demoMode;
    }

    /**
     * Bookings an administrator assigned to this account and that it still holds. Reserved
     * capacity is not an assignment (DLV-D01), and a booking moved to someone else is not
     * this account's any more.
     *
     * @param  Builder<Booking>  $query
     */
    #[Scope]
    protected function assignedTo(Builder $query, User $user): void
    {
        $query->whereNotNull('assigned_at')->whereIn('status', ['confirmed', 'completed', 'no_show'])
            ->whereHas('provider', fn ($provider) => $provider->where('user_id', $user->getKey()));
    }

    /**
     * Confirmed remote bookings that have not ended and have no meeting link yet (LNK-8):
     * a passive indicator, with no deadline (SCOPE-PND-07 stays open).
     *
     * @param  Builder<Booking>  $query
     */
    #[Scope]
    protected function awaitingMeetingLink(Builder $query, CarbonImmutable $now): void
    {
        $query->where('status', 'confirmed')->where('delivery_method', DeliveryMethod::Remote->value)
            ->meetingNotOver($now)->whereDoesntHave('meetingLink');
    }

    /**
     * Bookings whose meeting has not ended for display: before ends_at, or before the effective
     * end of a meeting switched to the external link after an accepted extension (F-02). The query
     * form of meetingEndsAt().
     *
     * @param  Builder<Booking>  $query
     */
    #[Scope]
    protected function meetingNotOver(Builder $query, CarbonImmutable $now): void
    {
        $query->where(fn ($q) => $q->where('ends_at', '>', $now)->orWhereExists(fn ($generation) => $generation->selectRaw('1')
            ->from('booking_rtc_sessions')->whereColumn('booking_rtc_sessions.booking_id', 'bookings.id')
            ->whereColumn('booking_rtc_sessions.scheduled_ends_at', 'bookings.ends_at')
            ->where('booking_rtc_sessions.end_reason', 'switched_to_link')->where('booking_rtc_sessions.effective_ends_at', '>', $now)));
    }

    /** @param Builder<Booking> $query */
    #[Scope]
    protected function awaitingAssignment(Builder $query, CarbonImmutable $now): void
    {
        $query->where('status', 'confirmed')->whereNull('assigned_at')->where('starts_at', '>', $now);
    }

    /**
     * Confirmed bookings that have not ended and whose provider or service is no longer
     * valid (BKE-FR-19), sessions in progress included (SCOPE-3.14).
     *
     * @param  Builder<Booking>  $query
     */
    #[Scope]
    protected function needsAttention(Builder $query, CarbonImmutable $now): void
    {
        $roles = array_values(array_filter(UserRole::cases(), fn (UserRole $role) => $role->canProvideServices()));
        $query->where('status', 'confirmed')->where('ends_at', '>', $now)->where(fn ($q) => $q
            ->whereDoesntHave('provider.user', fn ($user) => $user->where('status', AccountStatus::Active)->whereIn('role', $roles))
            ->orWhereDoesntHave('service', fn ($service) => $service->where('is_active', true))
            ->orWhere(function ($q) {
                foreach (DeliveryMethod::cases() as $method) {
                    $q->orWhere(fn ($q) => $q->where('delivery_method', $method->value)->when($method->isEnabled(),
                        fn ($q) => $q->whereDoesntHave('service', fn ($service) => $service->where('supports_'.$method->value, true))));
                }
            })
            ->orWhereNotExists(fn ($link) => $link->selectRaw('1')->from('service_eligibilities')
                ->whereColumn('service_eligibilities.service_id', 'bookings.service_id')
                ->whereColumn('service_eligibilities.service_provider_id', 'bookings.reserved_provider_id')));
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
