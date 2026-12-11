<?php

namespace App\Services\Booking;

use App\AuditAction;
use App\AuditSubject;
use App\DeliveryMethod;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingMeetingLink;
use App\Models\BookingRtcSession;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\ResolvedMeetingChannel;
use App\Services\Catalog\OperationalFailure;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;
use Throwable;

/**
 * Administration of confirmed bookings (BKE-FR-12 to 20). Every write re-reads the
 * administrator under lock, takes the engine's total lock order, and records the audit
 * entry and the booking event in its own transaction. A booking is only ever compared
 * with bookings of its own kind, demo or real, whatever the current mode. These
 * operations stay available while the gate is closed: existing bookings must be served.
 * Entering a new booking (createForBeneficiary) does not: it needs the open gate (MB-D7).
 * Cancelling, rescheduling and reassigning to another provider remove the meeting link in
 * the same transaction (LNK-5). Those changes and closing also end the booking's active meeting
 * generation in that transaction (ANIS-RTC-005 6.5); a link is refused while the booking's channel
 * is an integrated meeting (ANIS-RTC-005 11).
 */
class BookingAdmin extends BookingService
{
    public const NOTICE_HOURS = 24;

    /**
     * A booking the administrator enters for a beneficiary (MB-D1 to D7). The gate, the
     * slots, the lead time, the horizon and the locks are those of a website booking.
     * No code is sent and the phone is never marked verified: the administrator attests
     * instead, and the actor, the attestation and the source are audited. The booking is
     * confirmed at once, awaits assignment, and its notice goes out after commit.
     *
     * @param  array<string, mixed>  $data  The seven beneficiary fields; the email may be empty.
     */
    public function createForBeneficiary(User $actor, int $serviceId, CarbonImmutable $startsAt, #[SensitiveParameter] array $data, bool $attested): Booking
    {
        $this->assertOutsideTransaction();
        if (! $attested) {
            throw new BookingRefused('attestation');
        }
        $data = $this->beneficiary($data, optionalEmail: true);
        $this->assertOpen($data['phone']);
        $this->availability->validateSlotSettings();
        $startsAt = $startsAt->utc();

        [$booking, $service] = $this->transaction(function () use ($actor, $serviceId, $startsAt, $data) {
            // Total lock order of a hold: catalog, phone, accounts, service, profiles, closures, bookings.
            $this->lockCatalog();
            $this->lockPhone($data['phone']);
            $this->assertOpen($data['phone']);
            $profiles = ServiceProvider::query()->whereHas('services', fn ($q) => $q->where('services.id', $serviceId))->get(['id', 'user_id']);
            $actor = User::query()->whereKey([...$profiles->pluck('user_id'), $actor->getKey()])->orderBy('id')->lockForUpdate()->get()->find($actor->getKey());
            if (! $actor || Gate::forUser($actor)->denies('manage-bookings')) {
                return new BookingRefused('forbidden');
            }
            $service = $this->lockServiceAndProfiles($serviceId, $profiles->pluck('id')->all());
            // Step 6a: the meeting channel, after closures and before bookings (ANIS-RTC-005 6.3).
            $channel = $this->rtc->channelForConfirmation();
            $slot = $service ? $this->lockedSlot($serviceId, $startsAt, $profiles->pluck('id')->all()) : null;
            if (! $slot) {
                return new BookingRefused('slot');
            }
            $date = $this->time->localDate($startsAt);
            [$free, $busy] = $this->freeAt($slot, $date);
            if ($free === []) {
                return new BookingRefused('slot');
            }

            $now = CarbonImmutable::now('UTC');
            $booking = new Booking;
            $booking->forceFill($data + [
                'service_id' => $serviceId, 'reserved_provider_id' => $this->leastBusy($free, $busy, $date),
                'delivery_method' => DeliveryMethod::Remote,
                'starts_at' => $startsAt, 'ends_at' => $slot['ends_at'],
                'duration_minutes' => $service->duration_minutes, 'buffer_minutes' => config('anis_booking.buffer_minutes'),
                // Never held: the hold ended when it began. A random token nobody knows, so
                // no website journey can ever reach this booking.
                'status' => 'confirmed', 'hold_expires_at' => $now, 'journey_token' => hash('sha256', Str::random(64)),
                'is_demo' => $this->isDemo(), 'reference' => $this->newReference(), 'confirmed_at' => $now, 'confirmation_status' => 'pending',
            ])->saveOrFail();
            AuditLog::record($actor, AuditAction::BookingCreatedByStaff, AuditSubject::Booking, $booking->id, [
                'status' => ['old' => null, 'new' => 'confirmed'],
                'source' => ['old' => null, 'new' => 'staff'],
                'identity_attested' => ['old' => null, 'new' => true],
            ]);
            $this->event($booking, 'created_by_staff');
            $this->event($booking, 'confirmed');
            $this->rtc->pin($booking, $channel);

            return [$booking, $service];
        });
        $this->notifyConfirmed($booking, $service);

        return $booking;
    }

    public function assign(User $actor, int $bookingId, int $providerId): Booking
    {
        return $this->operate($actor, $bookingId, fn () => [$providerId], function (User $actor, Booking $found, Service $service) use ($providerId) {
            $provider = ServiceProvider::query()->whereKey($providerId)->lockForUpdate()->first();
            $bookable = $provider && $this->stillBookable($found, $service, $provider);
            $booking = $this->confirmed($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            if ($booking->starts_at <= CarbonImmutable::now('UTC')) {
                return new BookingRefused('started');
            }
            if ($booking->assigned_at !== null && $booking->reserved_provider_id === $providerId) {
                return $booking;
            }
            if (! $bookable || ! $this->isFree($booking, $providerId)) {
                return new BookingRefused('provider');
            }
            $before = $this->snapshot($booking);
            $action = $booking->assigned_at === null ? AuditAction::BookingAssigned : AuditAction::BookingReassigned;
            $booking->forceFill(['reserved_provider_id' => $providerId, 'assigned_at' => CarbonImmutable::now('UTC')])->saveOrFail();
            $this->record($actor, $action, $booking, $before);
            if ($action === AuditAction::BookingReassigned) {
                $this->dropMeetingLink($actor, $booking);
                $this->rtc->invalidate($booking, 'reassigned', $actor);
            }

            return $booking;
        });
    }

    /** The reference stays. The assignment is dropped unless the same provider is kept (BKE-FR-14). */
    public function reschedule(User $actor, int $bookingId, CarbonImmutable $startsAt, bool $keepProvider = false, bool $exception = false, ?string $reason = null): Booking
    {
        $startsAt = $startsAt->utc();
        $eligible = fn (Booking $found) => ServiceProvider::query()
            ->whereHas('services', fn ($q) => $q->where('services.id', $found->service_id))->pluck('id')->all();

        return $this->operate($actor, $bookingId, $eligible, function (User $actor, Booking $found, Service $service, array $locked) use ($startsAt, $keepProvider, $exception, $reason) {
            $date = $this->time->localDate($startsAt);
            $slot = collect($this->availability->candidateSlots($service->id, $date, $date, $found->delivery_method, true, $locked))
                ->first(fn ($slot) => $slot['starts_at']->equalTo($startsAt));
            $booking = $this->confirmed($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            if ($refusal = $this->noticeRefusal($booking, $exception, $reason, false)) {
                return $refusal;
            }
            if (! $slot || $booking->starts_at->equalTo($startsAt)) {
                return new BookingRefused('slot');
            }
            $busy = $this->occupancy($slot['provider_ids'], $this->time->startOfLocalDay($date), $this->time->endOfLocalDay($date), [$booking->id], true, $booking->is_demo);
            $free = $this->freeProviders($slot, $busy, config('anis_booking.buffer_minutes'));
            if ($free === []) {
                return new BookingRefused('slot');
            }
            $keep = $keepProvider && $booking->assigned_at !== null;
            if ($keep && ! in_array($booking->reserved_provider_id, $free, true)) {
                return new BookingRefused('provider');
            }
            $before = $this->snapshot($booking);
            $late = $this->isLate($booking);
            $booking->forceFill([
                'starts_at' => $startsAt, 'ends_at' => $slot['ends_at'], 'duration_minutes' => $service->duration_minutes,
                'buffer_minutes' => config('anis_booking.buffer_minutes'),
                'reserved_provider_id' => $keep ? $booking->reserved_provider_id : $this->leastBusy($free, $busy, $date),
                'assigned_at' => $keep ? $booking->assigned_at : null,
                'rescheduled_at' => CarbonImmutable::now('UTC'), 'reminded_at' => null,
            ])->saveOrFail();
            $this->record($actor, AuditAction::BookingRescheduled, $booking, $before);
            if ($late) {
                $this->record($actor, AuditAction::BookingException24h, $booking, null, $this->reason($reason));
            }
            $this->dropMeetingLink($actor, $booking);
            $this->rtc->invalidate($booking, 'rescheduled', $actor);

            return $booking;
        });
    }

    public function cancel(User $actor, int $bookingId, ?string $reason, bool $exception = false): Booking
    {
        return $this->operate($actor, $bookingId, null, function (User $actor, Booking $found) use ($reason, $exception) {
            $booking = $this->confirmed($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            if ($refusal = $this->noticeRefusal($booking, $exception, $reason, true)) {
                return $refusal;
            }
            $before = $this->snapshot($booking);
            $booking->forceFill(['status' => 'cancelled'])->saveOrFail();
            $this->record($actor, AuditAction::BookingCancelled, $booking, $before, $this->reason($reason));
            if ($this->isLate($booking)) {
                $this->record($actor, AuditAction::BookingException24h, $booking, null, $this->reason($reason));
            }
            $this->dropMeetingLink($actor, $booking);
            $this->rtc->invalidate($booking, 'booking_cancelled', $actor);

            return $booking;
        });
    }

    /** Completed or no-show: by hand, and only once the session has started (BKE-FR-17). */
    public function close(User $actor, int $bookingId, bool $attended): Booking
    {
        return $this->operate($actor, $bookingId, null, function (User $actor, Booking $found) use ($attended) {
            $booking = $this->confirmed($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            if ($booking->starts_at > CarbonImmutable::now('UTC')) {
                return new BookingRefused('not_started');
            }
            $before = $this->snapshot($booking);
            $booking->forceFill(['status' => $attended ? 'completed' : 'no_show'])->saveOrFail();
            $this->record($actor, $attended ? AuditAction::BookingCompleted : AuditAction::BookingNoShow, $booking, $before);
            // The meeting does not change the result, and the result does not depend on it (D-06-C09).
            $this->rtc->invalidate($booking, 'closed', $actor);

            return $booking;
        });
    }

    /** Claimed under lock, at most once a minute (BKE-FR-20); sent after commit. */
    public function resendConfirmation(User $actor, int $bookingId): Booking
    {
        $this->assertOutsideTransaction();
        [$booking, $service] = $this->operate($actor, $bookingId, null, function (User $actor, Booking $found, Service $service) {
            $booking = $this->confirmed($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            $now = CarbonImmutable::now('UTC');
            if ($booking->starts_at <= $now) {
                return new BookingRefused('started');
            }
            if (! $booking->allowsMessages()) {
                return new BookingRefused('message');
            }
            if (max($booking->confirmed_at, $booking->confirmation_attempted_at) > $now->subMinute()) {
                return new BookingRefused('wait');
            }
            $booking->forceFill(['confirmation_status' => 'pending', 'confirmation_attempted_at' => $now])->saveOrFail();
            $this->record($actor, AuditAction::BookingConfirmationResent, $booking);

            return [$booking, $service];
        });
        $this->notifyConfirmed($booking, $service);

        return $booking;
    }

    /** The administrator reminded the beneficiary by hand (SIM-D05). Nothing is sent from here. */
    public function markReminded(User $actor, int $bookingId): Booking
    {
        return $this->operate($actor, $bookingId, null, function (User $actor, Booking $found) {
            $booking = $this->confirmed($found);
            if ($booking instanceof BookingRefused || $booking->reminded_at !== null) {
                return $booking;
            }
            if (! $booking->allowsMessages()) {
                return new BookingRefused('message');
            }
            if (! $booking->needsReminder() || $booking->localDate() !== $this->tomorrow()) {
                return new BookingRefused('reminder');
            }
            $booking->forceFill(['reminded_at' => CarbonImmutable::now('UTC')])->saveOrFail();
            $this->record($actor, AuditAction::BookingReminded, $booking);

            return $booking;
        });
    }

    /**
     * Set or replace the current meeting link (LNK-1 to LNK-3): independent of confirmation
     * and assignment, on a confirmed remote booking of the current kind that has not ended.
     * The link is checked here, never fetched, and never reaches the audit or an event.
     */
    public function setMeetingLink(User $actor, int $bookingId, #[SensitiveParameter] mixed $url): Booking
    {
        $url = BookingMeetingLink::normalize($url) ?? throw new BookingRefused('link');

        return $this->operate($actor, $bookingId, null, function (User $actor, Booking $found) use ($url) {
            $booking = $this->linkable($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            // LNK guard (ANIS-RTC-005 11, VER-BE-09): never a link beside an integrated meeting. The
            // generation is read current under the booking lock (N-04-C04).
            if (in_array($this->rtc->channelOf($booking, lock: true), [ResolvedMeetingChannel::Rtc, ResolvedMeetingChannel::RtcUnavailable], true)) {
                return new BookingRefused('rtc_channel');
            }
            $link = BookingMeetingLink::query()->where('booking_id', $booking->id)->first();
            $existed = $link !== null;
            $current = $link?->readableUrl();
            if ($current === $url) {
                return $booking;
            }
            if ($existed && $current === null) {
                // An unreadable link (review finding L-1) cannot be compared or updated in place.
                $link->delete();
                $link = null;
            }
            $this->assignUrl($link ?? (new BookingMeetingLink)->forceFill(['booking_id' => $booking->id]), $url)
                ->forceFill(['set_by' => $actor->id])->saveOrFail();
            $this->recordLink($actor, $existed ? AuditAction::BookingMeetingLinkReplaced : AuditAction::BookingMeetingLinkSet, $booking, $existed, true);

            return $booking;
        });
    }

    /**
     * R10: switch the booking's integrated meeting to the external link, for good (ANIS-RTC-005 11;
     * N-04). An explicit confirmation and a reason are required. In the booking's own lock order the
     * generation is claimed and every grant revoked; the audit row carries the actor and the reason.
     * The booking's status, result and ends_at are not touched (N-04-C08). Returns the claim's outcome
     * (RtcProvisioner::switchToLink); the end is verified after commit (RtcFallback).
     *
     * @return 'claimed'|'closed'|'switched'|'ending'
     */
    public function switchToLink(User $actor, int $bookingId, ?string $reason, bool $confirmed): string
    {
        if (! $confirmed) {
            throw new BookingRefused('confirm_permanent');
        }
        $reason = $this->reason($reason) ?? throw new BookingRefused('reason');

        return $this->operate($actor, $bookingId, null, function (User $actor, Booking $found) use ($reason) {
            $booking = $this->confirmed($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            $channel = $this->rtc->channelOf($booking, lock: true);
            if ($channel === ResolvedMeetingChannel::None) {
                return new BookingRefused($booking->delivery_method === DeliveryMethod::Remote ? 'meeting_over' : 'status');
            }
            // On the link already: by an earlier switch (reported as it is, nothing written), or never on RTC.
            if ($channel === ResolvedMeetingChannel::Link) {
                $latest = BookingRtcSession::query()->where('booking_id', $booking->id)->orderByDesc('generation')->lockForUpdate()->first();

                return $latest?->status === 'ended' && $latest->end_reason === 'switched_to_link' ? 'switched' : new BookingRefused('already_link');
            }
            $outcome = $this->rtc->switchToLink($booking, $actor);
            if (in_array($outcome, ['already_link', 'end_unverified'], true)) {
                return new BookingRefused($outcome);
            }
            // Audited once, by the call that switched it; a repeated call only reports the state.
            if (in_array($outcome, ['claimed', 'closed'], true)) {
                AuditLog::record($actor, AuditAction::MeetingSwitchedToLink, AuditSubject::Booking, $booking->id, ['meeting_channel' => ['old' => 'rtc', 'new' => 'link']], $reason);
                $this->event($booking, 'meeting_switched_to_link');
            }

            return $outcome;
        });
    }

    /**
     * R9 (RTC-FR-11): end the booking's integrated meeting now. The booking itself, its result and
     * its time are unchanged (D-06-C09); the room is deleted and verified by the enforcer.
     */
    public function endMeeting(User $actor, int $bookingId, ?string $reason): Booking
    {
        $reason = $this->reason($reason) ?? throw new BookingRefused('reason');

        return $this->operate($actor, $bookingId, null, function (User $actor, Booking $found) use ($reason) {
            $booking = $this->confirmed($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            if (! $this->rtc->endByAdministrator($booking, $actor)) {
                return new BookingRefused('no_meeting');
            }
            AuditLog::record($actor, AuditAction::MeetingEndedByAdmin, AuditSubject::Booking, $booking->id, null, $reason);
            $this->event($booking, 'meeting_ended_by_admin');

            return $booking;
        });
    }

    /** Remove the current meeting link. It stays valid at the meeting provider (owner control 6). */
    public function removeMeetingLink(User $actor, int $bookingId): Booking
    {
        return $this->operate($actor, $bookingId, null, function (User $actor, Booking $found) {
            $booking = $this->linkable($found);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            $this->dropMeetingLink($actor, $booking);

            return $booking;
        });
    }

    public function tomorrow(): string
    {
        return CarbonImmutable::now($this->time->zone())->addDay()->format('Y-m-d');
    }

    /** Whether changing this booking needs the documented exception (BKE-FR-16). */
    public function isLate(Booking $booking): bool
    {
        return $booking->starts_at < CarbonImmutable::now('UTC')->addHours(self::NOTICE_HOURS);
    }

    /**
     * Advisory list for the screen; assign() decides again under lock.
     *
     * @return Collection<int, ServiceProvider>
     */
    public function assignableProviders(Booking $booking): Collection
    {
        $service = $booking->service;

        return $service->providers()->with('user')->orderBy('service_providers.id')->get()
            ->filter(fn (ServiceProvider $provider) => $this->stillBookable($booking, $service, $provider, false) && $this->isFree($booking, $provider->id, false))
            ->values();
    }

    /**
     * Advisory slots of one local day; reschedule() decides again under lock.
     *
     * @return list<array{starts_at: string, time: string, keeps: bool}>
     */
    public function rescheduleSlots(Booking $booking, string $date): array
    {
        $slots = $this->availability->candidateSlots($booking->service_id, $date, $date, $booking->delivery_method);
        $busy = $slots === [] ? [] : $this->occupancy(array_unique(array_merge(...array_column($slots, 'provider_ids'))),
            $slots[0]['starts_at'], end($slots)['ends_at'], [$booking->id], false, $booking->is_demo);
        $offered = [];
        foreach ($slots as $slot) {
            $free = $this->freeProviders($slot, $busy, config('anis_booking.buffer_minutes'));
            if ($free !== [] && ! $slot['starts_at']->equalTo($booking->starts_at)) {
                $offered[] = ['starts_at' => $slot['starts_at']->toIso8601String(), 'time' => $this->time->localTime($slot['starts_at']),
                    'keeps' => $booking->assigned_at !== null && in_array($booking->reserved_provider_id, $free, true)];
            }
        }

        return $offered;
    }

    /**
     * Total lock order: catalog, users, service, providers, closures. The operation then
     * reads availability and locks the booking last. The catalog lock keeps the
     * discovered row current: every operation that moves a booking holds it.
     *
     * @param  ?Closure(Booking): list<int>  $providers  Further profiles the operation may use.
     */
    private function operate(User $actor, int $bookingId, ?Closure $providers, Closure $operation): mixed
    {
        return $this->transaction(function () use ($actor, $bookingId, $providers, $operation) {
            $this->lockCatalog();
            $found = Booking::query()->find($bookingId);
            if (! $found) {
                return new BookingRefused('status');
            }
            $ids = array_values(array_unique([$found->reserved_provider_id, ...($providers ? $providers($found) : [])]));
            $accounts = ServiceProvider::query()->whereKey($ids)->pluck('user_id')->all();
            $actor = User::query()->whereKey([...$accounts, $actor->getKey()])->orderBy('id')->lockForUpdate()->get()->find($actor->getKey());
            if (! $actor || Gate::forUser($actor)->denies('manage-bookings')) {
                return new BookingRefused('forbidden');
            }
            $service = Service::query()->whereKey($found->service_id)->sharedLock()->firstOrFail();
            ServiceProvider::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if (! DB::table('operation_locks')->where('name', 'closures')->sharedLock()->first()) {
                throw new LogicException('Missing closures lock.');
            }

            return $operation($actor, $found, $service, $ids);
        });
    }

    private function confirmed(Booking $found): Booking|BookingRefused
    {
        $booking = Booking::query()->whereKey($found->id)->lockForUpdate()->firstOrFail();

        return $booking->status === 'confirmed' ? $booking : new BookingRefused('status');
    }

    /** The locked booking when a link may be set or removed: confirmed, remote, not ended, current kind. */
    /**
     * Put the link on its model, which encrypts it (review finding L3-F1). Laravel passes the
     * plain link as an argument to Model::setAttribute() and Encrypter::encrypt(), so any
     * exception thrown there carries it in its stack trace when PHP records arguments. That
     * exception is replaced here, in a frame whose only link argument is redacted: nothing of
     * it is chained, copied or reported. Saving stays outside, so database failures keep their
     * own handling (BookingService::transaction()).
     */
    private function assignUrl(BookingMeetingLink $link, #[SensitiveParameter] string $url): BookingMeetingLink
    {
        try {
            return $link->forceFill(['url' => $url]);
        } catch (Throwable $failure) {
            $linkId = $link->getKey();

            throw new MeetingLinkFailure(MeetingLinkFailure::ASSIGN, (int) $link->booking_id, $linkId === null ? null : (int) $linkId, $failure::class, OperationalFailure::context($failure)['thrown_at']);
        }
    }

    private function linkable(Booking $found): Booking|BookingRefused
    {
        $booking = $this->confirmed($found);
        if ($booking instanceof BookingRefused) {
            return $booking;
        }
        if ($booking->is_demo !== $this->isDemo()) {
            return new BookingRefused('kind');
        }

        return $booking->acceptsMeetingLink() ? $booking : new BookingRefused('link_closed');
    }

    /**
     * Removed in the transaction of the operation that makes it stale (LNK-5): cancelling,
     * rescheduling, or reassigning to another provider. The booking is already locked.
     */
    private function dropMeetingLink(User $actor, Booking $booking): void
    {
        if (BookingMeetingLink::query()->where('booking_id', $booking->id)->delete() > 0) {
            $this->recordLink($actor, AuditAction::BookingMeetingLinkRemoved, $booking, true, false);
        }
    }

    /** Presence only, never the link (LNK-6). */
    private function recordLink(User $actor, AuditAction $action, Booking $booking, bool $before, bool $after): void
    {
        AuditLog::record($actor, $action, AuditSubject::Booking, $booking->id, ['meeting_link' => ['old' => $before, 'new' => $after]]);
        $this->event($booking, str_replace('booking.', '', $action->value));
    }

    private function isFree(Booking $booking, int $providerId, bool $lock = true): bool
    {
        $slot = ['starts_at' => $booking->starts_at, 'ends_at' => $booking->ends_at, 'provider_ids' => [$providerId]];
        $busy = $this->occupancy([$providerId], $booking->starts_at, $booking->ends_at, [$booking->id], $lock, $booking->is_demo);

        return $this->freeProviders($slot, $busy, $booking->buffer_minutes) !== [];
    }

    private function noticeRefusal(Booking $booking, bool $exception, ?string $reason, bool $reasonAlways): ?BookingRefused
    {
        if ($booking->starts_at <= CarbonImmutable::now('UTC')) {
            return new BookingRefused('started');
        }
        if ($this->isLate($booking) && ! $exception) {
            return new BookingRefused('exception');
        }
        if (($reasonAlways || $this->isLate($booking)) && $this->reason($reason) === null) {
            return new BookingRefused('reason');
        }

        return null;
    }

    private function reason(?string $reason): ?string
    {
        $reason = Service::trimName((string) $reason);

        return mb_strlen($reason) >= 10 && mb_strlen($reason) <= 500 ? $reason : null;
    }

    /** @return array<string, int|string|bool> Operational fields only, never beneficiary data (BKE-FR-25). */
    private function snapshot(Booking $booking): array
    {
        return [
            'status' => $booking->status,
            'reserved_provider_id' => $booking->reserved_provider_id,
            'assigned' => $booking->assigned_at !== null,
            'starts_at' => $booking->starts_at->utc()->format('Y-m-d H:i:s'),
            'ends_at' => $booking->ends_at->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /** @param  ?array<string, int|string|bool>  $before */
    private function record(User $actor, AuditAction $action, Booking $booking, ?array $before = null, ?string $reason = null): void
    {
        $changes = [];
        foreach ($before === null ? [] : $this->snapshot($booking) as $field => $new) {
            if ($before[$field] !== $new) {
                $changes[$field] = ['old' => $before[$field], 'new' => $new];
            }
        }
        AuditLog::record($actor, $action, AuditSubject::Booking, $booking->id, $changes, $reason);
        $this->event($booking, str_replace('booking.', '', $action->value));
    }
}
