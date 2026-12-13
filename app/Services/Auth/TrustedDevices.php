<?php

namespace App\Services\Auth;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Staff devices trusted after a full sign-in (DEC-AUTH-004, PND-AUTH-03 to 06).
 *
 * - Staff only: a beneficiary has no other factor, so no device is ever trusted for them.
 * - Granted by an explicit choice, after the password and the code.
 * - Fixed 30 days from the grant, never renewed by use.
 * - It spares the code only: the password is asked every time.
 * - The cookie holds a random token; only its hash is stored. Laravel encrypts the cookie.
 */
class TrustedDevices
{
    public function grant(User $user): void
    {
        $token = Str::random(64);
        $days = (int) config('auth.trusted_devices.days');

        TrustedDevice::create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays($days),
            'created_at' => now(),
        ]);

        Cookie::queue(Cookie::make(
            name: (string) config('auth.trusted_devices.cookie'),
            value: $token,
            minutes: $days * 24 * 60,
            path: '/',
            secure: null,
            httpOnly: true,
            sameSite: 'lax',
        ));
    }

    /**
     * Whether this request comes from a device the user trusted, still within its 30 days.
     */
    public function trusts(Request $request, User $user): bool
    {
        $token = $request->cookie((string) config('auth.trusted_devices.cookie'));

        if (! is_string($token) || $token === '' || ! $user->role->isStaff()) {
            return false;
        }

        $device = TrustedDevice::where('user_id', $user->getKey())
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first();

        if (! $device) {
            return false;
        }

        $device->forceFill(['last_used_at' => now()])->save();

        return true;
    }

    /**
     * Withdraw the trust of every device of the user. Returns how many were trusted.
     */
    public function revokeAll(User $user): int
    {
        return TrustedDevice::where('user_id', $user->getKey())->delete();
    }

    public function forgetCookie(): void
    {
        Cookie::queue(Cookie::forget((string) config('auth.trusted_devices.cookie')));
    }
}
