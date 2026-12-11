<?php

namespace App\Services\Booking;

use App\DeliveryMethod;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\BookingCodeNotification;
use App\Notifications\BookingConfirmationNotification;
use App\PhoneNumber;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BusinessTime;
use App\Services\Catalog\OperationalFailure;
use App\Services\Concurrency\LockWait;
use App\Services\Rtc\RtcProvisioner;
use App\WhatsAppSendStatus;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;
use Throwable;

/**
 * Booking application operations of the beneficiary (E2 to E4), and the booking gate.
 * BookingAdmin adds the administrator's operations on the same locks and checks.
 */
class BookingService
{
    /** Look-around of occupancy(), in minutes: it must cover the longest extension plus the buffer. */
    protected const OCCUPANCY_WINDOW_MINUTES = 60;

    /** The longest meeting extension (RTC-EXT policy: one extension of 5, 10 or 15 minutes). */
    protected const MAX_EXTENSION_MINUTES = 15;

    /** The seven beneficiary fields (BKE-BR-06), for every channel. */
    public const BENEFICIARY_RULES = [
        'name' => ['required', 'string', 'max:150'],
        'email' => ['required', 'email:rfc', 'max:191'],
        'phone' => ['required', 'string'],
        'city' => ['required', 'string', 'max:150'],
        'hospital' => ['required', 'string', 'max:150'],
        'age' => ['required', 'integer', 'between:0,130'],
        'gender' => ['required', 'in:male,female'],
    ];

    /** The email rule of a booking the administrator enters (MB-D5). */
    public const OPTIONAL_EMAIL_RULES = ['nullable', 'email:rfc', 'max:191'];

    public function __construct(
        protected AvailabilityService $availability,
        private AvailabilityImpact $impact,
        protected BusinessTime $time,
        private LockWait $lockWait,
        private DemoCodeFile $demoCode,
        protected RtcProvisioner $rtc,
    ) {}

    /** "demo" or "live" while the gate is open, null while it is closed. */
    public function openMode(): ?string
    {
        return $this->gate()['open'] ? config('anis_booking.mode') : null;
    }

    /**
     * The single reference for the gate (AVL-FR-18, 19 and 22). Readiness comes from the
     * code alone: no setting replaces it. "live" also needs the owner's approval, which
     * is recorded in the code and cannot be given from the environment.
     *
     * @return array{mode: string, impact: bool, review: bool, ready: bool, enabled: bool, approved: bool, open: bool}
     */
    public function gate(): array
    {
        $mode = config('anis_booking.mode');
        $impact = ! $this->impact->isProvisional();
        $review = $this->reviewPathReady();
        $enabled = in_array($mode, ['demo', 'live'], true);
        $approved = $mode !== 'live' || config('anis_booking.live_approved') === true;

        return [
            'mode' => $enabled ? $mode : 'off', 'impact' => $impact, 'review' => $review, 'ready' => $impact && $review,
            'enabled' => $enabled, 'approved' => $approved, 'open' => $impact && $review && $enabled && $approved,
        ];
    }

    /** Affected bookings are refused, listed and handled by the administrator (DLV-D05, BKE-FR-22). */
    protected function reviewPathReady(): bool
    {
        return true;
    }

    /** Demo and real bookings never see, block or turn into one another (BKE-FR-28). */
    protected function isDemo(): bool
    {
        return config('anis_booking.mode') === 'demo';
    }

    /**
     * Internal read API: real availability, without provider IDs or capacity.
     * Display is advisory; hold() rechecks under locks. A journey's own hold does not
     * hide its slot from that journey, which may choose it again.
     *
     * @return list<array{starts_at: string, ends_at: string, local_start: string}>
     */
    public function availableSlots(int $serviceId, string $from, string $to, DeliveryMethod $method = DeliveryMethod::Remote, #[SensitiveParameter] ?string $journey = null): array
    {
        $this->demoCode->prune();
        $slots = $this->availability->candidateSlots($serviceId, $from, $to, $method);
        if ($slots === []) {
            return [];
        }
        $busy = $this->occupancy(array_unique(array_merge(...array_column($slots, 'provider_ids'))),
            $slots[0]['starts_at'], end($slots)['ends_at'],
            $journey === null ? [] : Booking::query()->where('journey_token', hash('sha256', $journey))->where('status', 'held')->pluck('id')->all());
        $buffer = config('anis_booking.buffer_minutes');

        return array_values(array_map(fn ($s) => [
            'starts_at' => $s['starts_at']->toIso8601String(),
            'ends_at' => $s['ends_at']->toIso8601String(),
            'local_start' => $s['starts_at']->setTimezone($this->time->zone())->format('Y-m-d H:i'),
        ], array_filter($slots, fn ($s) => $this->freeProviders($s, $busy, $buffer) !== [])));
    }

    /**
     * Create or atomically replace this journey's hold. Repeats do not renew it.
     * $replaces is this journey's own hold, when the phone number is being corrected.
     * The seven beneficiary fields are allow-listed here for every caller.
     */
    public function hold(int $serviceId, CarbonImmutable $startsAt, #[SensitiveParameter] array $data, #[SensitiveParameter] string $journey, ?int $replaces = null): Booking
    {
        $data = $this->beneficiary($data);
        $this->assertOpen($data['phone']);
        $this->assertJourney($journey);
        $this->availability->validateSlotSettings();
        $minutes = config('anis_booking.hold_minutes');
        if (! is_int($minutes) || $minutes < 1 || $minutes > 30) {
            throw new BookingRefused('settings');
        }
        $startsAt = $startsAt->utc();

        return $this->transaction(function () use ($serviceId, $startsAt, $data, $journey, $minutes, $replaces) {
            // The existing catalog mutex is first in the approved total order.
            // It also serializes this small installation's hold/swap operations.
            $this->lockCatalog();
            $this->lockPhone($data['phone']);
            $this->assertOpen($data['phone']);
            // A successful confirmation ends its journey (BKE-FR-08), so a repeated
            // request can never open a second booking with the same token.
            if (Booking::query()->where('journey_token', hash('sha256', $journey))->where('is_demo', $this->isDemo())->whereNotNull('confirmed_at')->exists()) {
                return new BookingRefused('journey');
            }

            // Discovery only. Eligibility and occupancy are read again under locks;
            // InnoDB repeatable-read snapshots must not decide a reservation.
            // Holds of the other mode are never read here, so never changed (BKE-FR-28).
            $old = Booking::query()->where('phone', $data['phone'])->where('is_demo', $this->isDemo())->where('status', 'held')->get();
            $profiles = ServiceProvider::query()->whereHas('services', fn ($q) => $q->where('services.id', $serviceId))
                ->orWhereIn('id', $old->pluck('reserved_provider_id'))->get(['id', 'user_id']);
            User::query()->whereKey($profiles->pluck('user_id'))->orderBy('id')->sharedLock()->get();
            $service = $this->lockServiceAndProfiles($serviceId, $profiles->pluck('id')->all());

            // Read eligibility and availability before taking any booking row locks.
            $date = $this->time->localDate($startsAt);
            $slot = $this->lockedSlot($serviceId, $startsAt, $profiles->pluck('id')->all());

            $holds = Booking::query()->where('phone', $data['phone'])->where('is_demo', $this->isDemo())->where('status', 'held')->lockForUpdate()->get();
            $current = null;
            foreach ($holds as $hold) {
                if ($this->expire($hold)) {
                    continue;
                }
                if (! hash_equals($hold->journey_token, hash('sha256', $journey))) {
                    return new BookingRefused('journey');
                }
                $current = $hold;
            }
            // A corrected phone number moves the journey: its hold under the previous
            // number is released only if this one succeeds, and its expiry is kept.
            $moved = Booking::query()->whereKey($replaces ?? 0)->where('journey_token', hash('sha256', $journey))->where('phone', '<>', $data['phone'])
                ->where('is_demo', $this->isDemo())->where('status', 'held')->lockForUpdate()->get()->reject(fn (Booking $hold) => $this->expire($hold));
            if (! $service) {
                return new BookingRefused('slot');
            }
            if (! $slot) {
                return new BookingRefused('slot');
            }
            [$free, $busy] = $this->freeAt($slot, $date, [...$moved->modelKeys(), ...($current ? [$current->id] : [])]);
            if ($free === []) {
                return new BookingRefused('slot');
            }
            $booking = $current ?? new Booking;
            $values = $data + [
                'service_id' => $serviceId, 'reserved_provider_id' => $this->leastBusy($free, $busy, $date),
                'delivery_method' => DeliveryMethod::Remote,
                'starts_at' => $startsAt, 'ends_at' => $slot['ends_at'],
                'duration_minutes' => $service->duration_minutes,
                'buffer_minutes' => config('anis_booking.buffer_minutes'),
                'status' => 'held', 'journey_token' => hash('sha256', $journey),
                'is_demo' => $this->isDemo(),
            ];
            // Exact repeats keep the original reservation and OTP.
            if ($current && $current->service_id === $serviceId && $current->starts_at->equalTo($startsAt)
                && in_array($current->reserved_provider_id, $free, true)
                && collect($data)->every(fn ($value, $key) => (string) $current->$key === (string) $value)) {
                return $current;
            }
            $booking->forceFill($values + [
                'hold_expires_at' => $current?->hold_expires_at ?? $moved->first()?->hold_expires_at ?? CarbonImmutable::now('UTC')->addMinutes($minutes),
                'otp_hash' => null, 'otp_generation' => null, 'otp_sent_at' => null, 'otp_expires_at' => null,
                'otp_invalidated_at' => null, 'otp_consumed_at' => null, 'otp_attempts' => 0, 'phone_verified_at' => null,
            ])->saveOrFail();
            $this->event($booking, $current ? 'hold_changed' : 'held');
            foreach ($moved as $hold) {
                $hold->forceFill(['status' => 'expired', 'otp_invalidated_at' => CarbonImmutable::now('UTC'), 'phone_verified_at' => null])->saveOrFail();
                $this->event($hold, 'hold_released');
            }

            return $booking;
        });
    }

    /** Reserve first; a failed reservation never sends a code. */
    public function start(int $serviceId, CarbonImmutable $startsAt, #[SensitiveParameter] array $data, #[SensitiveParameter] string $journey): Booking
    {
        $this->assertOutsideTransaction();
        $hold = $this->hold($serviceId, $startsAt, $data, $journey);
        $this->sendCode($hold->id, $hold->phone, $journey);

        return $hold->fresh();
    }

    public function sendCode(int $bookingId, #[SensitiveParameter] string $phone, #[SensitiveParameter] string $journey): void
    {
        $this->assertOutsideTransaction();
        $phone = $this->phone($phone);
        $this->assertOpen($phone);
        $this->assertJourney($journey);
        $plain = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = Hash::make($plain);
        $generation = (string) Str::uuid();
        $this->transaction(function () use ($bookingId, $phone, $journey, $hash, $generation) {
            $this->lockPhone($phone);
            $booking = $this->ownedHold($bookingId, $phone, $journey);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            $now = CarbonImmutable::now('UTC');
            $issued = $this->phoneEvents($phone, 'otp_issued')->where('booking_events.created_at', '>', $now->subMinutes(15));
            if ((clone $issued)->count() >= 3
                || (clone $issued)->where('booking_events.created_at', '>', $now->subSeconds(60))->exists()
                || $this->lockedOut($phone)) {
                return new BookingRefused('throttle');
            }
            if ($booking->phone_verified_at !== null) {
                return new BookingRefused('journey');
            }
            $booking->forceFill([
                'otp_hash' => $hash, 'otp_generation' => $generation, 'otp_expires_at' => $now->addMinutes(5)->min($booking->hold_expires_at),
                'otp_sent_at' => null, 'otp_invalidated_at' => null, 'otp_consumed_at' => null, 'otp_attempts' => 0,
            ])->saveOrFail();
            $this->event($booking, 'otp_issued');

            return true;
        });

        $sent = false;
        try {
            Notification::route('whatsapp', $phone)->notify(new BookingCodeNotification($plain, $bookingId, $generation));
            $sent = true;
        } catch (Throwable) {
            // No exception text or request body: either can contain the phone or OTP.
        }

        $this->transaction(function () use ($bookingId, $phone, $hash, $sent) {
            $this->lockPhone($phone);
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            // A late result must never approve/invalidate a newer code or a swapped hold.
            if (! hash_equals((string) $booking->otp_hash, $hash)) {
                return true;
            }
            if ($this->expire($booking)) {
                return true;
            }
            $booking->forceFill($sent
                ? ['otp_sent_at' => CarbonImmutable::now('UTC')]
                : ['otp_invalidated_at' => CarbonImmutable::now('UTC')])->saveOrFail();
            $this->event($booking, $sent ? 'otp_sent' : 'otp_send_failed');

            return true;
        });
        if (! $sent) {
            throw new BookingRefused('send');
        }
    }

    /**
     * Independent proof for this hold only. Does not confirm a booking, consume
     * the code (E3 confirms and consumes atomically), or authenticate a user.
     */
    public function verifyCode(int $bookingId, #[SensitiveParameter] string $phone, #[SensitiveParameter] string $journey, #[SensitiveParameter] string $code): bool
    {
        $phone = $this->phone($phone);
        $this->assertOpen($phone);
        $this->assertJourney($journey);

        return $this->transaction(function () use ($bookingId, $phone, $journey, $code) {
            $this->lockPhone($phone);
            $booking = $this->ownedHold($bookingId, $phone, $journey);
            if ($booking instanceof BookingRefused) {
                return $booking;
            }
            if ($this->lockedOut($phone)) {
                return new BookingRefused('throttle');
            }
            if (! $booking->otp_sent_at || $booking->otp_invalidated_at || $booking->otp_consumed_at
                || ! $booking->otp_expires_at || $booking->otp_expires_at <= CarbonImmutable::now('UTC')) {
                return false;
            }
            $valid = preg_match('/^[0-9]{6}$/D', $code) === 1 && Hash::check($code, $booking->otp_hash);
            if (! $valid) {
                $booking->otp_attempts++;
                $failures = $this->phoneEvents($phone, 'otp_failed')
                    ->where('booking_events.created_at', '>', CarbonImmutable::now('UTC')->subMinutes(15))->count();
                if ($failures >= 4) {
                    $booking->otp_invalidated_at = CarbonImmutable::now('UTC');
                    $booking->phone_verified_at = null;
                    $this->event($booking, 'otp_locked');
                }
                $booking->saveOrFail();
                $this->event($booking, 'otp_failed');

                return false;
            }
            if ($booking->phone_verified_at === null) {
                $booking->phone_verified_at = CarbonImmutable::now('UTC');
                $booking->saveOrFail();
                $this->event($booking, 'phone_verified');
            }

            return true;
        });
    }

    /**
     * The last step of a journey: prove the phone, then confirm. Safe to repeat, also
     * after a lost answer. Null means the code is wrong or no longer usable.
     */
    public function verifyAndConfirm(int $bookingId, #[SensitiveParameter] string $phone, #[SensitiveParameter] string $journey, #[SensitiveParameter] string $code): ?Booking
    {
        try {
            return $this->confirm($bookingId, $phone, $journey);
        } catch (BookingRefused $refusal) {
            if ($refusal->reason !== 'unverified') {
                throw $refusal;
            }
        }
        try {
            if (! $this->verifyCode($bookingId, $phone, $journey, $code)) {
                return null;
            }
        } catch (BookingRefused $refusal) {
            // A simultaneous request may have confirmed it meanwhile: confirm() decides.
            if ($refusal->reason !== 'journey') {
                throw $refusal;
            }
        }

        return $this->confirm($bookingId, $phone, $journey);
    }

    /**
     * Turn this journey's verified hold into a confirmed booking and consume its code,
     * atomically. Repeats return the same booking and send nothing. The notice goes
     * out after commit and its outcome never changes the booking.
     */
    public function confirm(int $bookingId, #[SensitiveParameter] string $phone, #[SensitiveParameter] string $journey): Booking
    {
        $this->assertOutsideTransaction();
        $phone = $this->phone($phone);
        $this->assertOpen($phone);
        $this->assertJourney($journey);

        [$booking, $service] = $this->transaction(function () use ($bookingId, $phone, $journey) {
            // Same total lock order as hold(): catalog, phone, users, services,
            // providers, closures, availability rows, bookings.
            $this->lockCatalog();
            $this->lockPhone($phone);
            $this->assertOpen($phone);

            // Discovery only: a hold changes under the phone lock, already taken.
            $found = Booking::query()->whereKey($bookingId)->where('phone', $phone)->where('is_demo', $this->isDemo())->first();
            if (! $found || ! hash_equals($found->journey_token, hash('sha256', $journey))) {
                return new BookingRefused('journey');
            }
            $userId = ServiceProvider::query()->whereKey($found->reserved_provider_id)->value('user_id');
            User::query()->whereKey($userId)->sharedLock()->first();
            $service = Service::query()->whereKey($found->service_id)->sharedLock()->firstOrFail();
            $provider = ServiceProvider::query()->whereKey($found->reserved_provider_id)->lockForUpdate()->firstOrFail();
            if (! DB::table('operation_locks')->where('name', 'closures')->sharedLock()->first()) {
                throw new LogicException('Missing closures lock.');
            }
            // Step 6a: the meeting channel, after closures and before bookings (ANIS-RTC-005 6.3).
            $channel = $this->rtc->channelForConfirmation();
            $bookable = $this->stillBookable($found, $service, $provider);

            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            if ($booking->status === 'confirmed') {
                return [$booking, null];
            }
            if ($this->expire($booking) || $booking->status !== 'held') {
                return new BookingRefused('journey');
            }
            if ($booking->phone_verified_at === null || $booking->otp_invalidated_at !== null || $booking->otp_consumed_at !== null) {
                return new BookingRefused('unverified');
            }
            $slot = ['starts_at' => $booking->starts_at, 'ends_at' => $booking->ends_at, 'provider_ids' => [$provider->id]];
            $busy = $this->occupancy([$provider->id], $booking->starts_at, $booking->ends_at, [$booking->id], true);
            if (! $bookable || $this->freeProviders($slot, $busy, $booking->buffer_minutes) === []) {
                return new BookingRefused('slot');
            }

            $now = CarbonImmutable::now('UTC');
            $booking->forceFill([
                'status' => 'confirmed', 'reference' => $this->newReference(), 'confirmed_at' => $now,
                'otp_consumed_at' => $now, 'confirmation_status' => 'pending',
            ])->saveOrFail();
            $this->event($booking, 'confirmed');
            $this->rtc->pin($booking, $channel);

            return [$booking, $service];
        });

        // Only the request that confirmed the hold sends (BKE-AC-10).
        if ($service !== null) {
            $this->notifyConfirmed($booking, $service);
        }

        return $booking;
    }

    /**
     * Current reads of what the hold was granted on. Lead time and horizon are rules
     * for choosing a slot, so they are not applied again to a slot already held.
     */
    protected function stillBookable(Booking $booking, Service $service, ServiceProvider $provider, bool $currentRead = true): bool
    {
        $provider->load(['user' => fn ($q) => $q->when($currentRead, fn ($q) => $q->sharedLock())]);
        if (! $service->is_active || ! $service->{'supports_'.$booking->delivery_method->value} || ! $booking->delivery_method->isEnabled()
            || ! $provider->isAssignable() || $booking->starts_at <= CarbonImmutable::now('UTC')
            || ! DB::table('service_eligibilities')->where('service_id', $service->id)
                ->where('service_provider_id', $provider->id)->when($currentRead, fn ($q) => $q->sharedLock())->first()) {
            return false;
        }
        $date = $this->time->localDate($booking->starts_at);
        foreach ($this->availability->effectiveWindows($provider->id, $date, $date, $booking->delivery_method, $currentRead) as [$start, $end]) {
            if ($booking->starts_at >= $start && $booking->ends_at <= $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * The part of the total lock order that follows the provider accounts: the service,
     * the profiles in ascending order, then the shared closures lock (BKE-TD-10).
     *
     * @param  list<int>  $profileIds
     */
    protected function lockServiceAndProfiles(int $serviceId, array $profileIds): ?Service
    {
        $service = Service::query()->whereKey($serviceId)->sharedLock()->first();
        ServiceProvider::query()->whereKey($profileIds)->orderBy('id')->lockForUpdate()->get();
        if (! DB::table('operation_locks')->where('name', 'closures')->sharedLock()->first()) {
            throw new LogicException('Missing closures lock.');
        }

        return $service;
    }

    /**
     * The slot starting at $startsAt, current read, offered by the given locked profiles
     * only. Null when the service, eligibility, availability, lead time or horizon refuse it.
     *
     * @param  list<int>  $profileIds
     * @return ?array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, provider_ids: list<int>}
     */
    protected function lockedSlot(int $serviceId, CarbonImmutable $startsAt, array $profileIds): ?array
    {
        $date = $this->time->localDate($startsAt);
        $slot = collect($this->availability->candidateSlots($serviceId, $date, $date, currentRead: true, providerIds: $profileIds))
            ->first(fn ($slot) => $slot['starts_at']->equalTo($startsAt));
        if ($slot) {
            // Only profiles actually locked by this transaction may reserve capacity.
            $slot['provider_ids'] = array_values(array_intersect($slot['provider_ids'], $profileIds));
        }

        return $slot;
    }

    /**
     * The slot's free providers and the locked occupancy of that local day.
     *
     * @param  list<int>  $except  Bookings of the same journey.
     * @return array{0: list<int>, 1: list<Booking>}
     */
    protected function freeAt(array $slot, string $date, array $except = []): array
    {
        $busy = $this->occupancy($slot['provider_ids'], $this->time->startOfLocalDay($date), $this->time->endOfLocalDay($date), $except, true);

        return [$this->freeProviders($slot, $busy, config('anis_booking.buffer_minutes')), $busy];
    }

    /** Unambiguous and random: it reveals neither an order nor a count. */
    protected function newReference(): string
    {
        do {
            $reference = 'ANS-';
            for ($i = 0; $i < 8; $i++) {
                $reference .= '23456789ABCDEFGHJKMNPQRSTUVWXYZ'[random_int(0, 30)];
            }
        } while (Booking::query()->where('reference', $reference)->exists());

        return $reference;
    }

    /** One automatic attempt (BKE-DEF-04), outside any lock. Never throws (DLV-C06). */
    protected function notifyConfirmed(Booking $booking, Service $service): void
    {
        $status = 'sent';
        try {
            Notification::route('whatsapp', $booking->phone)->notify(new BookingConfirmationNotification(
                $booking->id, $booking->reference, $service->name, $booking->delivery_method->label(),
                $booking->starts_at->setTimezone($this->time->zone())->format('Y-m-d H:i'),
            ));
        } catch (Throwable $failure) {
            // No exception text: it can contain the phone. An uncertain message may
            // still arrive, so a manual resend must be able to tell the two apart.
            $status = WhatsAppSendStatus::fromException($failure) === WhatsAppSendStatus::Uncertain ? 'uncertain' : 'failed';
        }

        try {
            $this->transaction(function () use ($booking, $status) {
                Booking::query()->whereKey($booking->id)->where('confirmation_status', 'pending')
                    ->update(['confirmation_status' => $status, 'confirmation_attempted_at' => CarbonImmutable::now('UTC')]);
                $this->event($booking, 'confirmation_'.$status);
            });
            $booking->refresh();
        } catch (Throwable $failure) {
            Log::error('Booking confirmation outcome was not recorded.', ['booking_id' => $booking->id, 'exception' => $failure::class]);
        }
    }

    /**
     * Put a booking in the account holder's list (SIM-D05). A matching phone is not proof:
     * numbers are reassigned and shared. The signed-in account proved its phone by code,
     * and the reference, random and sent to the beneficiary only, proves the booking.
     */
    public function claim(User $user, #[SensitiveParameter] string $reference): bool
    {
        return $this->transaction(function () use ($user, $reference) {
            $user = User::query()->whereKey($user->getKey())->sharedLock()->first();
            if (! $user?->phone || ! $user->isActive() || ! $user->role->isBeneficiary()) {
                return false;
            }
            $booking = Booking::query()->where('reference', strtoupper(trim($reference)))->where('is_demo', $this->isDemo())->lockForUpdate()->first();
            if (! $booking || $booking->phone !== $user->phone || ($booking->user_id !== null && $booking->user_id !== $user->id)) {
                return false;
            }
            if ($booking->user_id === null) {
                $booking->forceFill(['user_id' => $user->id])->saveOrFail();
                $this->event($booking, 'claimed');
            }

            return true;
        });
    }

    /**
     * The account holder's own proven bookings, of the current kind only.
     *
     * @return Collection<int, Booking>
     */
    public function ownedBy(User $user): Collection
    {
        return Booking::query()->with(['service', 'provider.user', 'currentResult', 'openReview', 'meetingLink', 'latestRtcSession'])->where('user_id', $user->getKey())->where('is_demo', $this->isDemo())
            ->whereNotNull('reference')->orderByDesc('starts_at')->limit(100)->get();
    }

    private function ownedHold(int $id, string $phone, string $journey): Booking|BookingRefused
    {
        $this->assertOpen($phone);
        $booking = Booking::query()->whereKey($id)->where('phone', $phone)->where('is_demo', $this->isDemo())->lockForUpdate()->first();
        if (! $booking || ! hash_equals($booking->journey_token, hash('sha256', $journey))) {
            return new BookingRefused('journey');
        }
        if ($this->expire($booking) || $booking->status !== 'held') {
            return new BookingRefused('journey');
        }

        return $booking;
    }

    private function expire(Booking $booking): bool
    {
        if ($booking->status === 'held' && $booking->hold_expires_at <= CarbonImmutable::now('UTC')) {
            $booking->forceFill(['status' => 'expired', 'otp_invalidated_at' => CarbonImmutable::now('UTC'), 'phone_verified_at' => null])->saveOrFail();
            $this->event($booking, 'expired');

            return true;
        }

        return $booking->status === 'expired';
    }

    /**
     * The bookings that keep these providers busy around [$from, $to] (ANIS-RTC-005-DATABASE 6):
     * the active ones, plus those of another status whose meeting still holds capacity (F-01).
     * Each carries an in-memory busyUntil, its end or later its extended end, without the
     * buffer; freeProviders() adds the buffer once. Under $lock every read is a locking read
     * in the engine's order: bookings first, then their meeting generations (F-03). Nothing
     * read here is saved.
     *
     * @param  list<int>  $except  Bookings of the same journey.
     * @return list<Booking>
     */
    protected function occupancy(array $providers, CarbonImmutable $from, CarbonImmutable $to, array $except = [], bool $lock = false, ?bool $demo = null): array
    {
        if (self::MAX_EXTENSION_MINUTES + (int) config('anis_booking.buffer_minutes') > self::OCCUPANCY_WINDOW_MINUTES) {
            throw new LogicException('The occupancy window no longer covers an extended meeting and its buffer.');
        }
        $columns = ['id', 'reserved_provider_id', 'status', 'starts_at', 'ends_at', 'buffer_minutes'];
        $around = fn () => Booking::query()->whereIn('reserved_provider_id', $providers)->where('is_demo', $demo ?? $this->isDemo())
            ->where('ends_at', '>=', $from->subMinutes(self::OCCUPANCY_WINDOW_MINUTES))->where('starts_at', '<=', $to->addMinutes(self::OCCUPANCY_WINDOW_MINUTES))
            ->when($except !== [], fn ($query) => $query->whereKeyNot($except))->when($lock, fn ($query) => $query->lockForUpdate());

        $active = $around()->active(CarbonImmutable::now('UTC'))->get($columns);
        // F-01: a booking closed or cancelled while its meeting holds capacity. Read without a
        // join, so the RTC rows below are always locked after the bookings.
        $ended = $around()->whereIn('status', ['completed', 'no_show', 'cancelled'])->get($columns);
        $holds = $this->rtcHolds([...$active->modelKeys(), ...$ended->modelKeys()], $lock);

        return $active->merge($ended->filter(fn (Booking $booking) => $holds->has($booking->id)))
            ->each(function (Booking $booking) use ($holds) {
                $extendedEnd = $holds->get($booking->id);
                $booking->busyUntil = $extendedEnd !== null && $extendedEnd > $booking->ends_at ? $extendedEnd : $booking->ends_at;
            })->values()->all();
    }

    /**
     * Unreleased meeting holds by booking id (DATABASE 6.1, 6.2): the latest extended end of a
     * generation with an extension and no release, or null for a generation whose end is claimed
     * but not verified. Generations without a hold are absent. An extended end is the later of
     * effective_ends_at and the scheduled end plus extended_seconds, so a reverted extension keeps
     * its time held until the earlier deadline is confirmed and its capacity released (7.2).
     *
     * @param  list<int>  $bookingIds
     * @return Collection<int, ?CarbonImmutable>
     */
    private function rtcHolds(array $bookingIds, bool $lock): Collection
    {
        if ($bookingIds === []) {
            return collect();
        }

        return BookingRtcSession::query()->whereIn('booking_id', $bookingIds)
            ->where(fn ($query) => $query->where(fn ($extended) => $extended->where('extended_seconds', '>', 0)->whereNull('capacity_released_at'))
                ->orWhere(fn ($ending) => $ending->where('status', 'ending')->whereNull('end_verified_at')))
            ->when($lock, fn ($query) => $query->lockForUpdate())->orderBy('id')
            ->get(['id', 'booking_id', 'scheduled_ends_at', 'effective_ends_at', 'extended_seconds', 'capacity_released_at'])
            ->groupBy('booking_id')
            ->map(fn ($generations) => $generations->filter(fn (BookingRtcSession $generation) => $generation->extended_seconds > 0 && $generation->capacity_released_at === null)
                ->map(fn (BookingRtcSession $generation) => $generation->effective_ends_at->max($generation->scheduled_ends_at->addSeconds($generation->extended_seconds)))
                ->max());
    }

    /**
     * Whether the assigned provider is busy if this booking's meeting ends at $newEnd (meeting
     * extension T1, D-09-C04). The caller holds the provider FOR UPDATE and the booking FOR UPDATE;
     * the occupancy read is a locking read (F-03). The booking's own times and buffer are used as
     * they are: only the end of its capacity moves.
     */
    public function extensionConflicts(Booking $booking, CarbonImmutable $newEnd): bool
    {
        $busy = $this->occupancy([$booking->reserved_provider_id], $booking->starts_at, $newEnd, [$booking->id], true, $booking->is_demo);
        $slot = ['starts_at' => $booking->starts_at, 'ends_at' => $newEnd, 'provider_ids' => [$booking->reserved_provider_id]];

        return $this->freeProviders($slot, $busy, $booking->buffer_minutes) === [];
    }

    /**
     * The provider with the fewest active bookings that local day, then the lowest id (BKE-TD-11).
     * A booking closed or cancelled during a meeting that still holds capacity (F-01) is not
     * counted: the count orders providers, while freeProviders() alone decides who is free
     * (RTC-G2-OBS-02).
     *
     * @param  non-empty-list<int>  $free
     */
    protected function leastBusy(array $free, array $busy, string $date): int
    {
        $counts = [];
        foreach ($free as $id) {
            $counts[$id] = count(array_filter($busy, fn ($b) => $b->reserved_provider_id === $id && in_array($b->status, ['confirmed', 'held'], true) && $this->time->localDate($b->starts_at) === $date));
        }
        usort($free, fn ($a, $b) => ($counts[$a] <=> $counts[$b]) ?: ($a <=> $b));

        return $free[0];
    }

    /**
     * A provider is free when no busy booking, until its end or extended end plus its own buffer,
     * overlaps the slot plus the new buffer. The buffer is added here only (N-03).
     *
     * @return list<int>
     */
    protected function freeProviders(array $slot, array $busy, int $buffer): array
    {
        return array_values(array_filter($slot['provider_ids'], function ($provider) use ($slot, $busy, $buffer) {
            foreach ($busy as $booking) {
                if ($booking->reserved_provider_id === $provider && $slot['starts_at'] < $booking->busyUntil()->addMinutes($booking->buffer_minutes)
                    && $booking->starts_at < $slot['ends_at']->addMinutes($buffer)) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function phoneEvents(string $phone, string $event): Builder
    {
        return DB::table('booking_events')->join('bookings', 'bookings.id', '=', 'booking_events.booking_id')
            ->where('bookings.phone', $phone)->where('booking_events.event', $event);
    }

    private function lockedOut(string $phone): bool
    {
        return $this->phoneEvents($phone, 'otp_locked')
            ->where('booking_events.created_at', '>', CarbonImmutable::now('UTC')->subMinutes(15))->exists();
    }

    protected function event(Booking $booking, string $event): void
    {
        DB::table('booking_events')->insert(['booking_id' => $booking->id, 'event' => $event, 'created_at' => CarbonImmutable::now('UTC')]);
    }

    protected function lockCatalog(): void
    {
        if (! DB::table('catalog_locks')->where('name', 'services')->lockForUpdate()->first()) {
            throw new LogicException('Missing catalog lock.');
        }
    }

    protected function lockPhone(string $phone): void
    {
        // InnoDB INSERT IGNORE takes a shared duplicate-key lock. Concurrent
        // upgrades to FOR UPDATE can deadlock; a no-op upsert takes X directly.
        DB::table('booking_phone_locks')->upsert([['phone' => $phone]], ['phone'], ['phone']);
        if (! DB::table('booking_phone_locks')->where('phone', $phone)->lockForUpdate()->first()) {
            throw new LogicException('Missing booking phone lock.');
        }
    }

    protected function assertOpen(string $phone): void
    {
        $gate = $this->gate();
        $mode = $gate['mode'];
        if (! $gate['open']) {
            if ($gate['enabled']) {
                // AVL-FR-19: the reason is for the operator, never for the visitor.
                Log::warning('Booking refused: bookings are switched on but the gate is closed.', Arr::only($gate, ['mode', 'impact', 'review', 'approved']));
            }
            throw new BookingRefused('closed');
        }
        if ($mode === 'demo' && ! in_array($phone, config('anis_booking.demo_phones', []), true)) {
            throw new BookingRefused('closed');
        }
    }

    private function assertJourney(string $journey): void
    {
        if (strlen($journey) < 32 || strlen($journey) > 256) {
            throw new BookingRefused('journey');
        }
    }

    private function phone(string $phone): string
    {
        return PhoneNumber::normalize($phone) ?? throw new BookingRefused('input');
    }

    /**
     * The seven fields, allow-listed. The email is optional only for a booking the
     * administrator enters (MB-D5): an empty one is stored as null, never replaced.
     *
     * @return array<string, mixed>
     */
    protected function beneficiary(array $data, bool $optionalEmail = false): array
    {
        $data['phone'] = is_string($data['phone'] ?? null) ? $this->phone($data['phone']) : null;
        $rules = self::BENEFICIARY_RULES;
        if ($optionalEmail) {
            $data['email'] = in_array($data['email'] ?? null, [null, ''], true) ? null : $data['email'];
            $rules['email'] = self::OPTIONAL_EMAIL_RULES;
        }
        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            throw new BookingRefused('input');
        }

        return $validator->validated();
    }

    protected function assertOutsideTransaction(): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Booking code delivery must run outside a transaction.');
        }
    }

    protected function transaction(Closure $operation): mixed
    {
        try {
            $result = $this->lockWait->run(fn () => DB::transaction($operation, 3), (int) config('anis_booking.lock_wait_seconds', 5), 'Booking');
        } catch (QueryException $failure) {
            // QueryException embeds bound beneficiary values. Never propagate it
            // to the framework logger, or attach it as the previous exception.
            Log::error('Booking database operation failed.', OperationalFailure::context($failure));

            throw new \RuntimeException('Booking database operation failed.');
        } finally {
            $this->demoCode->prune();
        }
        // Commit expiry and failed-attempt state before returning a business refusal.
        if ($result instanceof BookingRefused) {
            throw $result;
        }

        return $result;
    }
}
