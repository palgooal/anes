<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    /** The booking mode; BookingConcurrencyLiveTest runs every race again in "live". */
    protected const MODE = 'demo';

    private array $workers = [];

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Requires separate connections to an isolated InnoDB database.');
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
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
        parent::tearDown();
    }

    private function service(): Service
    {
        $service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $provider = ServiceProvider::factory()->create();
        $service->providers()->attach($provider);
        app(AvailabilityService::class)->createRule(User::factory()->admin()->create(), $provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);

        return $service;
    }

    public function test_two_phones_cannot_reserve_the_same_capacity(): void
    {
        $service = $this->service();
        $results = $this->race([
            ['op' => 'hold', 'service' => $service->id],
            ['op' => 'hold', 'service' => $service->id, 'phone' => '966551234568'],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_modes_racing_for_the_same_slot_phone_and_journey_do_not_affect_each_other(): void
    {
        $service = $this->service();
        $results = $this->race([
            ['op' => 'hold', 'service' => $service->id, 'mode' => 'demo'],
            ['op' => 'hold', 'service' => $service->id, 'mode' => 'live'],
        ]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'result'));
        $this->assertNotSame($results[0]['value'], $results[1]['value']);
        $this->assertTrue(Booking::query()->findOrFail($results[0]['value'])->is_demo);
        $this->assertFalse(Booking::query()->findOrFail($results[1]['value'])->is_demo);
    }

    public function test_one_phone_cannot_hold_two_slots_from_different_journeys(): void
    {
        $service = $this->service();
        $results = $this->race([
            ['op' => 'hold', 'service' => $service->id],
            ['op' => 'hold', 'service' => $service->id, 'time' => '09:00', 'journey' => str_repeat('b', 40)],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_partial_overlap_across_services_cannot_double_book_provider(): void
    {
        $service = $this->service();
        $other = Service::factory()->active()->create(['duration_minutes' => 30]);
        $other->providers()->attach($service->providers()->sole()->id);
        $results = $this->race([
            ['op' => 'hold', 'service' => $service->id],
            ['op' => 'hold', 'service' => $other->id, 'time' => '07:30', 'phone' => '966551234568'],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_concurrent_sends_issue_only_one_code(): void
    {
        $service = $this->service();
        $this->assertSame('ok', $this->race([['op' => 'hold', 'service' => $service->id]])[0]['result']);
        $booking = Booking::query()->sole();
        $results = $this->race(array_fill(0, 2, ['op' => 'send', 'booking' => $booking->id]));
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertSame(1, DB::table('booking_events')->where('event', 'otp_issued')->count());
    }

    public function test_concurrent_wrong_attempts_are_not_lost(): void
    {
        $service = $this->service();
        $this->race([['op' => 'hold', 'service' => $service->id]]);
        $booking = Booking::query()->sole();
        $this->race([['op' => 'send', 'booking' => $booking->id]]);
        $results = $this->race(array_fill(0, 5, ['op' => 'verify', 'booking' => $booking->id]));
        $this->assertSame(array_fill(0, 5, 'ok'), array_column($results, 'result'));
        $this->assertSame(5, $booking->fresh()->otp_attempts);
        $this->assertNotNull($booking->fresh()->otp_invalidated_at);
    }

    public function test_hold_rechecks_availability_after_waiting_for_provider_lock(): void
    {
        $service = $this->service();
        $provider = $service->providers()->sole();
        DB::beginTransaction();
        ServiceProvider::query()->whereKey($provider->id)->lockForUpdate()->first();
        $results = $this->race([['op' => 'hold', 'service' => $service->id]], function () use ($provider) {
            $this->waitForQuery('service_providers');
            DB::table('availability_rules')->where('service_provider_id', $provider->id)->update(['end_time' => '09:30']);
            DB::commit();
        });
        $this->assertSame('refused', $results[0]['result']);
        $this->assertSame('slot', $results[0]['reason']);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_hold_rechecks_eligibility_after_waiting_for_service_lock(): void
    {
        $service = $this->service();
        DB::beginTransaction();
        Service::query()->whereKey($service->id)->lockForUpdate()->first();
        $results = $this->race([['op' => 'hold', 'service' => $service->id]], function () use ($service) {
            $this->waitForQuery('services');
            DB::table('service_eligibilities')->where('service_id', $service->id)->delete();
            DB::commit();
        });
        $this->assertSame('refused', $results[0]['result']);
        $this->assertSame('slot', $results[0]['reason']);
        $this->assertDatabaseCount('bookings', 0);
    }

    private function verifiedHold(Service $service): Booking
    {
        return Booking::factory()->create([
            'service_id' => $service->id, 'reserved_provider_id' => $service->providers()->sole()->id,
            'phone' => '966551234567', 'journey_token' => hash('sha256', str_repeat('a', 40)),
            'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00', 'duration_minutes' => 60,
            'phone_verified_at' => now(), 'is_demo' => static::MODE === 'demo',
        ]);
    }

    public function test_concurrent_confirmations_produce_one_booking_reference_and_notice(): void
    {
        $booking = $this->verifiedHold($this->service());
        $results = $this->race(array_fill(0, 4, ['op' => 'confirm', 'booking' => $booking->id]));
        $this->assertSame(array_fill(0, 4, 'ok'), array_column($results, 'result'));
        $this->assertSame(array_fill(0, 4, $booking->fresh()->reference), array_column($results, 'value'));
        $this->assertSame(1, array_sum(array_column($results, 'notices')));
        $this->assertSame(['confirmed', 'confirmation_sent'], DB::table('booking_events')->orderBy('id')->pluck('event')->all());
    }

    public function test_confirmation_and_competing_hold_never_both_take_the_capacity(): void
    {
        $service = $this->service();
        $booking = $this->verifiedHold($service);
        $results = $this->race([
            ['op' => 'confirm', 'booking' => $booking->id],
            ['op' => 'hold', 'service' => $service->id, 'time' => '07:30', 'phone' => '966551234568', 'journey' => str_repeat('b', 40)],
        ]);
        $this->assertSame(['ok', 'refused'], array_column($results, 'result'));
        $this->assertSame('slot', $results[1]['reason']);
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_confirmation_and_swap_of_the_same_hold_leave_one_consistent_booking(): void
    {
        $service = $this->service();
        $booking = $this->verifiedHold($service);
        [$confirm, $swap] = $this->race([
            ['op' => 'confirm', 'booking' => $booking->id],
            ['op' => 'hold', 'service' => $service->id, 'time' => '10:00'],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], [$confirm['result'], $swap['result']]);
        $fresh = $booking->fresh();
        $this->assertSame($confirm['result'] === 'ok' ? ['confirmed', '07:00'] : ['held', '10:00'], [$fresh->status, $fresh->starts_at->format('H:i')]);
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_confirmation_rechecks_availability_after_waiting_for_provider_lock(): void
    {
        $service = $this->service();
        $booking = $this->verifiedHold($service);
        DB::beginTransaction();
        ServiceProvider::query()->whereKey($booking->reserved_provider_id)->lockForUpdate()->first();
        $results = $this->race([['op' => 'confirm', 'booking' => $booking->id]], function () use ($booking) {
            $this->waitForQuery('service_providers');
            DB::table('availability_rules')->where('service_provider_id', $booking->reserved_provider_id)->update(['end_time' => '10:30']);
            DB::commit();
        });
        $this->assertSame('refused', $results[0]['result']);
        $this->assertSame('slot', $results[0]['reason']);
        $this->assertSame('held', $booking->fresh()->status);
    }

    private function waitForQuery(string $table): void
    {
        $deadline = microtime(true) + 10;
        do {
            if (DB::table('information_schema.PROCESSLIST')->where('ID', '<>', DB::raw('CONNECTION_ID()'))
                ->where('DB', DB::connection()->getDatabaseName())->where('INFO', 'like', '%'.$table.'%')->exists()) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        $this->fail('Worker did not wait for the expected resource lock.');
    }

    private function race(array $specs, ?\Closure $afterStart = null): array
    {
        $start = sys_get_temp_dir().'/anis-e2-race-'.bin2hex(random_bytes(8));
        $this->files[] = $start;
        $readyFiles = [];
        foreach ($specs as $i => $spec) {
            $ready = $start.'-'.$i;
            $readyFiles[] = $ready;
            $this->files[] = $ready;
            $process = proc_open([PHP_BINARY, base_path('tests/Support/booking-race-worker.php'), json_encode($spec + ['mode' => static::MODE, 'start' => $start, 'ready' => $ready])],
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
            $decoded = json_decode($output, true);
            $results[] = ['decoded' => $decoded, 'output' => $output.$errors];
        }
        $this->workers = [];

        foreach ($results as $result) {
            $this->assertIsArray($result['decoded'], $result['output']);
            $this->assertNotSame('error', $result['decoded']['result'], $result['output']);
        }

        return array_column($results, 'decoded');
    }
}
