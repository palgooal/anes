<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Notifications\BookingCodeNotification;
use Carbon\CarbonImmutable;
use Closure;
use Database\Seeders\Support\DemoSeedGuard;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * The local fallback demonstration without Meta (DLV-D12, option B): the latest booking
 * code, and nothing else, in a file no disk or route serves. It only replaces the
 * delivery; issuing, verifying, limits and the gate stay in BookingService.
 *
 * What the file may hold is decided by the bookings alone: a code no live hold accepts
 * is removed after every booking operation, and every few seconds by the scheduler.
 * Without a running scheduler nothing is written.
 */
class DemoCodeFile
{
    private const WATCHED = 'anis-demo-booking-code-watched';

    private const WATCHED_SECONDS = 20;

    public function __construct(private Application $app, private ?string $file = null, private ?string $databaseFile = null)
    {
        // Not storage/app/private: the "local" disk serves that folder over HTTP.
        $this->file ??= storage_path('app/demo-booking-code.txt');
        $this->databaseFile ??= database_path('anis-demo.sqlite');
    }

    /** Opted in, on a local installation. */
    public function isEnabled(): bool
    {
        return $this->app->environment() === 'local' && config('anis_booking.demo_code_file') === true;
    }

    /** Every condition of the fallback. The caller has established the "log" driver. */
    public function accepts(#[SensitiveParameter] string $phone): bool
    {
        return $this->isEnabled()
            && config('anis_booking.mode') === 'demo'
            && in_array($phone, config('anis_booking.demo_phones', []), true)
            && $this->isDemoDatabase();
    }

    /** @throws RuntimeException when the code is not delivered: the send has failed. */
    public function write(BookingCodeNotification $notification): void
    {
        if (! Cache::has(self::WATCHED)) {
            throw new RuntimeException('The demo booking code is not watched by the scheduler.');
        }
        $this->locked(function ($handle) use ($notification) {
            // A late delivery of a replaced code must not overwrite a newer one.
            if (! $this->usable()->whereKey($notification->bookingId)->where('otp_generation', $notification->generation)->exists()) {
                throw new RuntimeException('The demo booking code is no longer current.');
            }
            if (! ftruncate($handle, 0) || fwrite($handle, $notification->code) !== strlen($notification->code) || ! fflush($handle)) {
                ftruncate($handle, 0);

                throw new RuntimeException('The demo booking code could not be written.');
            }
        });
    }

    /** Empty the file unless its code is still usable. Never fails a booking operation. */
    public function prune(): void
    {
        if ($this->app->environment() !== 'local' || ! is_file($this->file)) {
            return;
        }
        try {
            // Reading and emptying under the same lock as write(): a newer code stays.
            $this->locked(function ($handle) {
                $code = (string) stream_get_contents($handle);
                if ($code !== '' && ! $this->isUsable($code)) {
                    ftruncate($handle, 0);
                }
            });
        } catch (Throwable) {
            // Retried by the next operation or the scheduler.
        }
    }

    /** The scheduler's turn. */
    public function watch(): void
    {
        $this->prune();
        if ($this->isEnabled()) {
            Cache::put(self::WATCHED, true, self::WATCHED_SECONDS);
        }
    }

    private function isUsable(#[SensitiveParameter] string $code): bool
    {
        try {
            return $this->usable()->pluck('otp_hash')->contains(fn (string $hash) => Hash::check($code, $hash));
        } catch (Throwable) {
            return false;
        }
    }

    /** @return Builder<Booking> */
    private function usable(): Builder
    {
        $now = CarbonImmutable::now('UTC');

        return Booking::query()->where('is_demo', true)->where('status', 'held')->where('hold_expires_at', '>', $now)
            ->whereNotNull('otp_hash')->where('otp_expires_at', '>', $now)
            ->whereNull('otp_invalidated_at')->whereNull('otp_consumed_at');
    }

    /** The dedicated demo database, by the checks that protect its seeder. */
    private function isDemoDatabase(): bool
    {
        try {
            $name = (string) config('database.default');
            $connection = config("database.connections.{$name}");

            return DemoSeedGuard::configurationProblem(
                configCached: $this->app->configurationIsCached(),
                environment: (string) $this->app->environment(),
                optIn: '1', // The opt-in of this feature is isEnabled().
                configuredDefault: $name,
                activeDefault: DB::getDefaultConnection(),
                connection: is_array($connection) ? $connection : null,
                databaseFile: $this->databaseFile,
            ) === null && DemoSeedGuard::connectionProblem(DB::connection(), $this->databaseFile) === null;
        } catch (Throwable) {
            return false;
        }
    }

    /** @param  Closure(resource): void  $operation */
    private function locked(Closure $operation): void
    {
        $handle = @fopen($this->file, 'c+');
        if ($handle === false) {
            throw new RuntimeException('The demo booking code file cannot be opened.');
        }
        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException('The demo booking code file cannot be locked.');
            }
            $operation($handle);
        } finally {
            fclose($handle);
        }
    }
}
