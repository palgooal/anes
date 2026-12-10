<?php

namespace Tests\Feature\Rtc;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Rtc\RtcRollbackGuard;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * Real row locks on the rtc_settings row (VER-DB-09; RTC05-V02, V03; V04-C04): separate PHP
 * processes on the isolated MariaDB test database, as BookingConcurrencyTest does. Skipped on
 * SQLite, which has no row locks.
 */
class RtcConcurrencyTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const JOURNEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private array $workers = [];

    private array $files = [];

    private Service $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Requires separate connections to an isolated InnoDB database.');
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($provider);
        app(AvailabilityService::class)->createRule($this->admin, $provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($this->workers as $worker) {
            proc_terminate($worker['process']);
            proc_close($worker['process']);
        }
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $this->removeRowsBlockingRollback();
        parent::tearDown();
    }

    /** A verified hold the worker's default phone and journey can confirm. */
    private function verifiedHold(string $time = '07:00', string $phone = '966551234567'): Booking
    {
        return Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->service->providers()->sole()->id,
            'phone' => $phone, 'journey_token' => hash('sha256', self::JOURNEY),
            'starts_at' => '2026-12-06 '.$time.':00', 'ends_at' => CarbonImmutable::parse('2026-12-06 '.$time, 'UTC')->addHour(), 'duration_minutes' => 60,
            'hold_expires_at' => now()->addMinutes(5), 'phone_verified_at' => now(), 'is_demo' => true,
        ]);
    }

    private function pinned(Booking $booking): bool
    {
        return BookingRtcSession::query()->where('booking_id', $booking->id)->exists();
    }

    /** Open a transaction holding the setting row, as a confirmation (shared) or a change (exclusive) does. */
    private function holdSettingRow(bool $exclusive, ?string $value = null): void
    {
        DB::beginTransaction();
        $query = DB::table('rtc_settings');
        ($exclusive ? $query->lockForUpdate() : $query->sharedLock())->get();
        if ($value !== null) {
            DB::table('rtc_settings')->update(['default_channel' => $value, 'updated_at' => now()]);
        }
    }

    public function test_a_confirmation_waiting_on_a_change_pins_the_value_that_change_commits(): void
    {
        foreach (['rtc' => true, 'link' => false] as $value => $expectPin) {
            $booking = $this->verifiedHold($value === 'rtc' ? '07:00' : '09:00', $value === 'rtc' ? '966551234567' : '966551234568');
            DB::table('rtc_settings')->update(['default_channel' => $value === 'rtc' ? 'link' : 'rtc']);
            $this->holdSettingRow(exclusive: true, value: $value);

            $results = $this->race([['op' => 'confirm', 'booking' => $booking->id, 'rtc' => true, 'phone' => $booking->phone]], function () {
                $this->waitForQuery('rtc_settings');
                DB::commit();
            });

            $this->assertSame('ok', $results[0]['result']);
            $this->assertSame($expectPin, $this->pinned($booking), "A confirmation that waited for a change to {$value} pins that value.");
        }
    }

    public function test_a_change_waits_for_a_confirmation_holding_the_row(): void
    {
        $this->holdSettingRow(exclusive: false);

        $results = $this->race([['op' => 'meeting-channel', 'actor' => $this->admin->id, 'to' => 'rtc', 'expected' => 'link']], function () {
            $this->waitForQuery('rtc_settings');
            // While the change waits, the confirmation still reads the earlier value.
            $this->assertSame('link', DB::table('rtc_settings')->value('default_channel'));
            DB::commit();
        });

        $this->assertSame(['ok', 'rtc'], [$results[0]['result'], $results[0]['value']]);
        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
    }

    public function test_two_administrators_with_the_same_seen_value_give_one_change_and_one_409(): void
    {
        $other = User::factory()->admin()->create();

        $results = $this->race([
            ['op' => 'meeting-channel', 'actor' => $this->admin->id, 'to' => 'rtc', 'expected' => 'link'],
            ['op' => 'meeting-channel', 'actor' => $other->id, 'to' => 'rtc', 'expected' => 'link'],
        ]);

        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertSame(['stale'], array_values(array_filter(array_column($results, 'reason'))));
        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::MeetingChannelChanged)->count());
    }

    public function test_confirmations_racing_a_change_never_deadlock_and_each_is_confirmed_once(): void
    {
        $first = $this->verifiedHold('07:00');
        $second = $this->verifiedHold('10:00', '966551234568');

        $results = $this->race([
            ['op' => 'confirm', 'booking' => $first->id, 'rtc' => true],
            ['op' => 'meeting-channel', 'actor' => $this->admin->id, 'to' => 'rtc', 'expected' => 'link', 'rtc' => true],
            ['op' => 'confirm', 'booking' => $second->id, 'rtc' => true, 'phone' => '966551234568'],
        ]);

        $this->assertSame(['ok', 'ok', 'ok'], array_column($results, 'result'));
        $this->assertSame(['confirmed', 'confirmed'], [$first->fresh()->status, $second->fresh()->status]);
        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
        // Each booking has at most one pin, whichever side of the change it committed on.
        $this->assertLessThanOrEqual(1, BookingRtcSession::query()->where('booking_id', $first->id)->count());
        $this->assertLessThanOrEqual(1, BookingRtcSession::query()->where('booking_id', $second->id)->count());
    }

    public function test_the_rollback_check_waits_for_a_pin_being_written_and_then_refuses(): void
    {
        $booking = Booking::factory()->create(['service_id' => $this->service->id, 'status' => 'confirmed', 'reference' => 'ANS-RTCPIN01', 'confirmed_at' => now()]);
        // A confirmation in progress: the setting row held shared and its pin not yet committed.
        $this->holdSettingRow(exclusive: false);
        BookingRtcSession::factory()->create(['booking_id' => $booking->id]);

        $results = $this->race([['op' => 'rtc-rollback']], function () {
            $this->waitForQuery('`rtc_settings` for update');
            DB::commit();
        });

        $this->assertSame(['ok', 'rollback_refused'], [$results[0]['result'], $results[0]['value']]);
        foreach (RtcRollbackGuard::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $this->assertTrue($this->pinned($booking));
    }

    /** Wait until another connection is running a statement containing $text (blocked on a lock). */
    private function waitForQuery(string $text): void
    {
        $deadline = microtime(true) + 10;
        do {
            if (DB::table('information_schema.PROCESSLIST')->where('ID', '<>', DB::raw('CONNECTION_ID()'))
                ->where('DB', DB::connection()->getDatabaseName())->where('INFO', 'like', '%'.$text.'%')->exists()) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        $this->fail('Worker did not wait for the expected resource lock.');
    }

    private function race(array $specs, ?Closure $afterStart = null): array
    {
        $start = sys_get_temp_dir().'/anis-rtc-race-'.bin2hex(random_bytes(8));
        $this->files[] = $start;
        $readyFiles = [];
        foreach ($specs as $i => $spec) {
            $ready = $start.'-'.$i;
            $readyFiles[] = $ready;
            $this->files[] = $ready;
            $process = proc_open([PHP_BINARY, base_path('tests/Support/booking-race-worker.php'), json_encode($spec + ['mode' => 'demo', 'start' => $start, 'ready' => $ready])],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $this->assertIsResource($process);
            $this->workers[] = ['process' => $process, 'pipes' => $pipes];
        }
        $deadline = microtime(true) + 30;
        while (count(array_filter($readyFiles, 'file_exists')) !== count($specs)) {
            clearstatcache();
            if (microtime(true) > $deadline) {
                $this->fail('Race workers did not become ready.');
            }
            usleep(10000);
        }
        touch($start);
        if ($afterStart !== null) {
            $afterStart();
        }
        $results = [];
        foreach ($this->workers as $worker) {
            $output = stream_get_contents($worker['pipes'][1]);
            $errors = stream_get_contents($worker['pipes'][2]);
            proc_close($worker['process']);
            $results[] = ['decoded' => json_decode($output, true), 'output' => $output.$errors];
        }
        $this->workers = [];

        foreach ($results as $result) {
            $this->assertIsArray($result['decoded'], $result['output']);
            $this->assertNotSame('error', $result['decoded']['result'], $result['output']);
        }

        return array_column($results, 'decoded');
    }
}
