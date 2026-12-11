<?php

namespace App\Services\Rtc;

use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Who may take part in a booking's meeting (ANIS-RTC-005 6.1, D-06-C03), derived on the server
 * on every request: the beneficiary is the account in bookings.user_id; the provider is the
 * active, eligible account of the assigned profile (review finding M-1). Administrators and
 * everyone else get no role. Nothing from the client decides a role.
 */
class RtcAccess
{
    /**
     * Engine lock steps 3 to 6 for a caller about to lock the booking (DATABASE 5.1): the
     * account and the profile's account shared, the service shared, the profile FOR UPDATE when $forUpdate (the
     * extension, D-09-C04), otherwise shared, the closures lock shared, then the eligibility row
     * shared, as stillBookable() reads it. Reads the booking
     * without a lock only to learn whose it is; the caller locks it next and calls role().
     */
    public function lockParticipants(int $bookingId, User $user, bool $forUpdate = false): ?Booking
    {
        $found = Booking::query()->whereKey($bookingId)->first(['id', 'user_id', 'service_id', 'reserved_provider_id', 'starts_at', 'delivery_method']);
        if ($found === null) {
            return null;
        }
        $providerUser = ServiceProvider::query()->whereKey($found->reserved_provider_id)->value('user_id');
        User::query()->whereKey(array_values(array_unique(array_filter([$user->getKey(), $providerUser]))))->orderBy('id')->sharedLock()->get();
        Service::query()->whereKey($found->service_id)->sharedLock()->first();
        $profiles = ServiceProvider::query()->whereKey($found->reserved_provider_id);
        ($forUpdate ? $profiles->lockForUpdate() : $profiles->sharedLock())->first();
        if (! DB::table('operation_locks')->where('name', 'closures')->sharedLock()->first()) {
            throw new LogicException('Missing closures lock.');
        }
        DB::table('service_eligibilities')->where('service_id', $found->service_id)->where('service_provider_id', $found->reserved_provider_id)->sharedLock()->first();

        return $found;
    }

    /**
     * The caller's role for the booking, or null. $booking is the row the caller then locked
     * FOR UPDATE; $found is what lockParticipants() locked for. If the booking moved to another
     * account, profile or service in between, the rows locked are the wrong ones: no role.
     * Every read here is a locking read of a row already locked, so it is current.
     *
     * @return 'beneficiary'|'provider'|null
     */
    public function role(Booking $booking, Booking $found, User $user): ?string
    {
        if ($booking->user_id !== $found->user_id || $booking->reserved_provider_id !== $found->reserved_provider_id || $booking->service_id !== $found->service_id) {
            return null;
        }
        $user = User::query()->whereKey($user->getKey())->sharedLock()->first();
        if ($user === null || ! $user->isActive() || $booking->reference === null) {
            return null;
        }
        if ($booking->user_id !== null && $booking->user_id === $user->id) {
            return $user->role->isBeneficiary() ? 'beneficiary' : null;
        }
        if ($booking->assigned_at === null || ! $user->role->canProvideServices()) {
            return null;
        }
        $provider = ServiceProvider::query()->whereKey($booking->reserved_provider_id)->where('user_id', $user->id)->sharedLock()->first() !== null;
        $eligible = $provider && DB::table('service_eligibilities')->where('service_id', $booking->service_id)
            ->where('service_provider_id', $booking->reserved_provider_id)->sharedLock()->first() !== null;

        return $eligible ? 'provider' : null;
    }
}
