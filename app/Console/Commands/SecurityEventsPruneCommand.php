<?php

namespace App\Console\Commands;

use App\Models\SecurityEvent;
use App\Models\TrustedDevice;
use App\Services\Auth\OtpLimiter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The daily clean-up of the sign-in security data, scheduled in routes/console.php:
 *
 * - security log entries older than the retention (90 days for now, DEC-AUTH-008);
 * - code limit events no rule reads any more (older than 48 hours);
 * - trusted devices past their 30 days.
 */
#[Signature('security-events:prune')]
#[Description('Delete security log entries past their retention and expired sign-in data')]
class SecurityEventsPruneCommand extends Command
{
    public function handle(OtpLimiter $limiter): int
    {
        $days = max(1, (int) config('auth.security_events.retention_days'));

        $events = SecurityEvent::where('created_at', '<', now()->subDays($days))->delete();
        $guardEvents = $limiter->prune();
        $devices = TrustedDevice::where('expires_at', '<', now())->delete();

        $this->info("Deleted {$events} security log entries older than {$days} days, {$guardEvents} code limit events and {$devices} expired trusted devices.");

        return self::SUCCESS;
    }
}
