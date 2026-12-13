<?php

namespace App\Services\Auth;

use App\Models\OneTimeCode;
use App\Models\User;
use App\SecurityEventType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cut every way into an account at once (DEC-AUTH-004, DEC-AUTH-006, PND-AUTH-04):
 * the open sessions, the codes not yet used, the trusted devices and any "remember me"
 * token. Called when the password changes or is reset, the number changes, the account
 * is suspended, the role changes, or the user asks to sign out everywhere.
 */
class AccountAccess
{
    /** invalidation_reason of codes cut by an account change. */
    public const ACCOUNT_CHANGED = 'account_changed';

    public function __construct(
        private TrustedDevices $trustedDevices,
        private SecurityLog $securityLog,
    ) {}

    /**
     * @param  string  $reason  A fixed label: password_reset, phone_changed, suspended, role_changed, user_request.
     */
    public function revoke(User $user, string $reason, ?User $actor = null): void
    {
        $this->trustedDevices->revokeAll($user);

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }

        OneTimeCode::where('user_id', $user->getKey())
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->update(['invalidated_at' => now(), 'invalidation_reason' => self::ACCOUNT_CHANGED, 'updated_at' => now()]);

        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        $this->securityLog->record(SecurityEventType::AccessRevoked, $user, context: ['reason' => $reason], actor: $actor);
    }
}
