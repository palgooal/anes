<?php

namespace App\Services\Booking;

use App\DeliveryMethod;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\BookingCodeNotification;
use App\PhoneNumber;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BusinessTime;
use App\Services\Catalog\OperationalFailure;
use App\Services\Concurrency\LockWait;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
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
 * E2 application operations. No public routes or confirmation in this batch.
 * The provisional impact binding keeps writes closed, even if mode is changed.
 */
class BookingService
{
    public function __construct(
        private AvailabilityService $availability,
        private AvailabilityImpact $impact,
        private BusinessTime $time,
        private LockWait $lockWait,
    ) {}

    /**
     * Internal read API: real availability, without provider IDs or capacity.
     * Display is advisory; hold() rechecks under locks.
     *
     * @return list<array{starts_at: string, ends_at: string, local_start: string}>
     */
    public function availableSlots(int $serviceId, string $from, string $to, DeliveryMethod $method = DeliveryMethod::Remote): array
    {
        $slots = $this->availability->candidateSlots($serviceId, $from, $to, $method);
        if ($slots === []) {
            return [];
        }
        $busy = $this->occupancy(array_unique(array_merge(...array_column($slots, 'provider_ids'))),
            $slots[0]['starts_at'], end($slots)['ends_at']);
        $buffer = config('anis_booking.buffer_minutes');

        return array_values(array_map(fn ($s) => [
            'starts_at' => $s['starts_at']->toIso8601String(),
            'ends_at' => $s['ends_at']->toIso8601String(),
            'local_start' => $s['starts_at']->setTimezone($this->time->zone())->format('Y-m-d H:i'),
        ], array_filter($slots, fn ($s) => $this->freeProviders($s, $busy, $buffer) !== [])));
    }

    /**
     * Create or atomically replace this journey's hold. Repeats do not renew it.
     * The seven beneficiary fields are allow-listed here for every caller.
     */
    public function hold(int $serviceId, CarbonImmutable $startsAt, #[SensitiveParameter] array $data, #[SensitiveParameter] string $journey): Booking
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

        return $this->transaction(function () use ($serviceId, $startsAt, $data, $journey, $minutes) {
            // The existing catalog mutex is first in the approved total order.
            // It also serializes this small installation's hold/swap operations.
            $this->lockCatalog();
            $this->lockPhone($data['phone']);
            $this->assertOpen($data['phone']);

            // Discovery only. Eligibility and occupancy are read again under locks;
            // InnoDB repeatable-read snapshots must not decide a reservation.
            $old = Booking::query()->where('phone', $data['phone'])->where('status', 'held')->get();
            $profiles = ServiceProvider::query()->whereHas('services', fn ($q) => $q->where('services.id', $serviceId))
                ->orWhereIn('id', $old->pluck('reserved_provider_id'))->get(['id', 'user_id']);
            User::query()->whereKey($profiles->pluck('user_id'))->orderBy('id')->sharedLock()->get();
            $service = Service::query()->whereKey($serviceId)->sharedLock()->first();
            ServiceProvider::query()->whereKey($profiles->pluck('id'))->orderBy('id')->lockForUpdate()->get();
            if (! DB::table('operation_locks')->where('name', 'closures')->sharedLock()->first()) {
                throw new LogicException('Missing closures lock.');
            }

            // Read eligibility and availability before taking any booking row locks.
            $date = $this->time->localDate($startsAt);
            $slot = collect($this->availability->candidateSlots($serviceId, $date, $date, currentRead: true, providerIds: $profiles->pluck('id')->all()))
                ->first(fn ($slot) => $slot['starts_at']->equalTo($startsAt));

            $holds = Booking::query()->where('phone', $data['phone'])->where('status', 'held')->lockForUpdate()->get();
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
            if (! $service) {
                return new BookingRefused('slot');
            }
            if (! $slot) {
                return new BookingRefused('slot');
            }
            // Only profiles actually locked by this transaction may reserve capacity.
            $slot['provider_ids'] = array_values(array_intersect($slot['provider_ids'], $profiles->pluck('id')->all()));
            $busy = $this->occupancy($slot['provider_ids'], $this->time->startOfLocalDay($date), $this->time->endOfLocalDay($date), $current?->id, true);
            $free = $this->freeProviders($slot, $busy, config('anis_booking.buffer_minutes'));
            if ($free === []) {
                return new BookingRefused('slot');
            }
            $counts = [];
            foreach ($free as $id) {
                $counts[$id] = count(array_filter($busy, fn ($b) => $b->reserved_provider_id === $id && $this->time->localDate($b->starts_at) === $date));
            }
            usort($free, fn ($a, $b) => ($counts[$a] <=> $counts[$b]) ?: ($a <=> $b));
            $booking = $current ?? new Booking;
            $values = $data + [
                'service_id' => $serviceId, 'reserved_provider_id' => $free[0],
                'delivery_method' => DeliveryMethod::Remote,
                'starts_at' => $startsAt, 'ends_at' => $slot['ends_at'],
                'duration_minutes' => $service->duration_minutes,
                'buffer_minutes' => config('anis_booking.buffer_minutes'),
                'status' => 'held', 'journey_token' => hash('sha256', $journey),
                'is_demo' => config('anis_booking.mode') === 'demo',
            ];
            // Exact repeats keep the original reservation and OTP.
            if ($current && $current->service_id === $serviceId && $current->starts_at->equalTo($startsAt)
                && in_array($current->reserved_provider_id, $free, true)
                && collect($data)->every(fn ($value, $key) => (string) $current->$key === (string) $value)) {
                return $current;
            }
            $booking->forceFill($values + [
                'hold_expires_at' => $current?->hold_expires_at ?? CarbonImmutable::now('UTC')->addMinutes($minutes),
                'otp_hash' => null, 'otp_generation' => null, 'otp_sent_at' => null, 'otp_expires_at' => null,
                'otp_invalidated_at' => null, 'otp_consumed_at' => null, 'otp_attempts' => 0, 'phone_verified_at' => null,
            ])->saveOrFail();
            $this->event($booking, $current ? 'hold_changed' : 'held');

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

    private function ownedHold(int $id, string $phone, string $journey): Booking|BookingRefused
    {
        $this->assertOpen($phone);
        $booking = Booking::query()->whereKey($id)->where('phone', $phone)->lockForUpdate()->first();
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

    /** @return list<Booking> */
    private function occupancy(array $providers, CarbonImmutable $from, CarbonImmutable $to, ?int $except = null, bool $lock = false): array
    {
        $query = Booking::query()->whereIn('reserved_provider_id', $providers)->active(CarbonImmutable::now('UTC'))
            ->where('ends_at', '>=', $from->subMinutes(60))->where('starts_at', '<=', $to->addMinutes(60));
        if ($except !== null) {
            $query->whereKeyNot($except);
        }
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get(['id', 'reserved_provider_id', 'starts_at', 'ends_at', 'buffer_minutes'])->all();
    }

    /** @return list<int> */
    private function freeProviders(array $slot, array $busy, int $buffer): array
    {
        return array_values(array_filter($slot['provider_ids'], function ($provider) use ($slot, $busy, $buffer) {
            foreach ($busy as $booking) {
                if ($booking->reserved_provider_id === $provider && $slot['starts_at'] < $booking->ends_at->addMinutes($booking->buffer_minutes)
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

    private function event(Booking $booking, string $event): void
    {
        DB::table('booking_events')->insert(['booking_id' => $booking->id, 'event' => $event, 'created_at' => CarbonImmutable::now('UTC')]);
    }

    private function lockCatalog(): void
    {
        if (! DB::table('catalog_locks')->where('name', 'services')->lockForUpdate()->first()) {
            throw new LogicException('Missing catalog lock.');
        }
    }

    private function lockPhone(string $phone): void
    {
        // InnoDB INSERT IGNORE takes a shared duplicate-key lock. Concurrent
        // upgrades to FOR UPDATE can deadlock; a no-op upsert takes X directly.
        DB::table('booking_phone_locks')->upsert([['phone' => $phone]], ['phone'], ['phone']);
        if (! DB::table('booking_phone_locks')->where('phone', $phone)->lockForUpdate()->first()) {
            throw new LogicException('Missing booking phone lock.');
        }
    }

    private function assertOpen(string $phone): void
    {
        // E5 replaces the provisional impact check and completes the readiness gate.
        if (! in_array(config('anis_booking.mode'), ['demo', 'live'], true) || $this->impact->isProvisional()) {
            throw new BookingRefused('closed');
        }
        if (config('anis_booking.mode') === 'demo' && ! in_array($phone, config('anis_booking.demo_phones', []), true)) {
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

    private function beneficiary(array $data): array
    {
        $data['phone'] = is_string($data['phone'] ?? null) ? $this->phone($data['phone']) : null;
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'phone' => ['required', 'string'],
            'city' => ['required', 'string', 'max:150'],
            'hospital' => ['required', 'string', 'max:150'],
            'age' => ['required', 'integer', 'between:0,130'],
            'gender' => ['required', 'in:male,female'],
        ]);
        if ($validator->fails()) {
            throw new BookingRefused('input');
        }

        return $validator->validated();
    }

    private function assertOutsideTransaction(): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Booking code delivery must run outside a transaction.');
        }
    }

    private function transaction(Closure $operation): mixed
    {
        try {
            $result = $this->lockWait->run(fn () => DB::transaction($operation, 3), (int) config('anis_booking.lock_wait_seconds', 5), 'Booking');
        } catch (QueryException $failure) {
            // QueryException embeds bound beneficiary values. Never propagate it
            // to the framework logger, or attach it as the previous exception.
            Log::error('Booking database operation failed.', OperationalFailure::context($failure));

            throw new \RuntimeException('Booking database operation failed.');
        }
        // Commit expiry and failed-attempt state before returning a business refusal.
        if ($result instanceof BookingRefused) {
            throw $result;
        }

        return $result;
    }
}
