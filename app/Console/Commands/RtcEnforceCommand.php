<?php

namespace App\Console\Commands;

use App\Services\Rtc\RtcEnforcer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The ANIS enforcer worker, layer L2 (ANIS-RTC-005 10.1; plan B9). It runs as its own long-lived
 * service on the server (a systemd unit, L2 of the Linux plan), not from the scheduler, because it
 * must act within about a second of a deadline. It also runs while RTC_ENABLED is false, to end the
 * meetings still live (6.4). A failed pass is logged by exception class only and the loop goes on.
 */
#[Signature('rtc:enforce {--once : Run one pass and stop} {--interval=1 : Seconds between passes} {--for=0 : Stop after this many seconds (0: never)}')]
#[Description('End integrated meetings at their effective end, verify the end, release capacity and remove unauthorized connections')]
class RtcEnforceCommand extends Command
{
    public function handle(RtcEnforcer $enforcer): int
    {
        $interval = max(0.2, (float) $this->option('interval'));
        $for = max(0, (int) $this->option('for'));
        $started = microtime(true);
        $failed = false;

        do {
            try {
                $pass = $enforcer->run();
                if ($this->option('once')) {
                    $this->line(json_encode($pass));
                }
            } catch (Throwable $exception) {
                $failed = true;
                Log::critical('rtc_enforcer_pass_failed', ['exception' => $exception::class, 'code' => (string) $exception->getCode()]);
            }
            if ($this->option('once') || ($for > 0 && microtime(true) - $started >= $for)) {
                break;
            }
            usleep((int) ($interval * 1_000_000));
        } while (true);

        return $failed && $this->option('once') ? self::FAILURE : self::SUCCESS;
    }
}
