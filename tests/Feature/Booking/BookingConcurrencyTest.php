<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Sessions\SessionResults;
use App\SessionOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

class BookingConcurrencyTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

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
        $this->removeRowsBlockingRollback();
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

    /** A confirmed session of yesterday, assigned to its provider, of this mode's kind. */
    private function pastSession(): Booking
    {
        $service = $this->service();

        return Booking::factory()->create([
            'service_id' => $service->id, 'reserved_provider_id' => $service->providers()->sole()->id, 'status' => 'confirmed',
            'starts_at' => '2026-11-30 07:00:00', 'ends_at' => '2026-11-30 08:00:00', 'duration_minutes' => 60,
            'reference' => 'ANS-RRRRRRRR', 'confirmed_at' => now()->subDays(2), 'assigned_at' => now()->subDays(2), 'is_demo' => static::MODE === 'demo',
        ]);
    }

    public function test_a_session_result_is_recorded_once_under_concurrency(): void
    {
        $booking = $this->pastSession();
        $author = $booking->provider->user_id;
        $results = $this->race(array_fill(0, 3, ['op' => 'result', 'booking' => $booking->id, 'actor' => $author]));

        $this->assertEqualsCanonicalizing(['ok', 'refused', 'refused'], array_column($results, 'result'));
        $this->assertSame(1, DB::table('session_results')->count());
    }

    public function test_a_correction_is_approved_once_under_concurrency(): void
    {
        config(['anis_booking.mode' => static::MODE]);
        $booking = $this->pastSession();
        $author = $booking->provider->user;
        $engine = app(SessionResults::class);
        $engine->record($author, $booking->id, SessionOutcome::Completed, null, null);
        $review = $engine->requestCorrection($author, $booking->id, SessionOutcome::Incomplete, 'Race reason', null, 'Race request');
        $admin = User::factory()->admin()->create()->id;

        $results = $this->race(array_fill(0, 3, ['op' => 'approve', 'review' => $review->id, 'actor' => $admin]));

        $this->assertEqualsCanonicalizing(['ok', 'refused', 'refused'], array_column($results, 'result'));
        $this->assertSame([1, 2], DB::table('session_results')->orderBy('version')->pluck('version')->all());
        $this->assertSame('approved', DB::table('session_result_reviews')->value('status'));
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

    public function test_an_administrator_booking_and_a_website_hold_cannot_reserve_the_same_capacity(): void
    {
        $service = $this->service();
        $admin = User::factory()->admin()->create()->id;
        $results = $this->race([
            ['op' => 'hold', 'service' => $service->id],
            ['op' => 'staff', 'service' => $service->id, 'phone' => '966551234568', 'actor' => $admin],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_two_administrator_bookings_cannot_reserve_the_same_capacity(): void
    {
        $service = $this->service();
        $admin = User::factory()->admin()->create()->id;
        $results = $this->race([
            ['op' => 'staff', 'service' => $service->id, 'actor' => $admin],
            ['op' => 'staff', 'service' => $service->id, 'phone' => '966551234568', 'actor' => $admin],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertSame(1, Booking::query()->where('status', 'confirmed')->count());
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

    /** @return array{0: Service, 1: ServiceProvider, 2: ServiceProvider, 3: int} */
    private function administration(): array
    {
        $service = $this->service();
        $second = ServiceProvider::factory()->create();
        $service->providers()->attach($second);
        $admin = User::factory()->admin()->create();
        app(AvailabilityService::class)->createRule($admin, $second, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);

        return [$service, $service->providers()->orderBy('service_providers.id')->first(), $second, $admin->id];
    }

    private function confirmedBooking(Service $service, ServiceProvider $provider, array $extra = []): Booking
    {
        return Booking::factory()->create($extra + [
            'service_id' => $service->id, 'reserved_provider_id' => $provider->id, 'status' => 'confirmed', 'confirmed_at' => now()->subDay(),
            'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00', 'duration_minutes' => 60,
            'is_demo' => static::MODE === 'demo', 'reference' => 'ANS-'.strtoupper(bin2hex(random_bytes(4))), 'phone' => '966551234567',
        ]);
    }

    public function test_two_overlapping_assignments_to_one_provider_cannot_both_succeed(): void
    {
        [$service, $first, $second, $admin] = $this->administration();
        $third = ServiceProvider::factory()->create();
        $bookings = [$this->confirmedBooking($service, $first), $this->confirmedBooking($service, $third, ['starts_at' => '2026-12-06 07:30:00', 'ends_at' => '2026-12-06 08:30:00'])];
        $other = User::factory()->admin()->create()->id;
        $results = $this->race([
            ['op' => 'assign', 'booking' => $bookings[0]->id, 'provider' => $second->id, 'actor' => $admin],
            ['op' => 'assign', 'booking' => $bookings[1]->id, 'provider' => $second->id, 'actor' => $other],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertSame(1, Booking::query()->where('reserved_provider_id', $second->id)->count());
    }

    public function test_an_availability_change_and_a_hold_never_both_succeed(): void
    {
        foreach (['leave', 'closure'] as $change) {
            $service = $this->service();
            $results = $this->race([
                ['op' => 'hold', 'service' => $service->id],
                ['op' => $change, 'provider' => $service->providers()->sole()->id, 'actor' => User::factory()->admin()->create()->id],
            ]);
            $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'), $change);
            DB::table('booking_events')->delete();
            DB::table('bookings')->delete();
            DB::table('availability_blocks')->delete();
        }
    }

    public function test_an_availability_change_and_an_assignment_never_both_succeed(): void
    {
        [$service, $first, $second, $admin] = $this->administration();
        $booking = $this->confirmedBooking($service, $first);
        [$assign, $leave] = $this->race([
            ['op' => 'assign', 'booking' => $booking->id, 'provider' => $second->id, 'actor' => $admin],
            ['op' => 'leave', 'provider' => $second->id, 'actor' => $second->user_id],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], [$assign['result'], $leave['result']]);
        $this->assertSame($assign['result'] === 'ok' ? $second->id : $first->id, $booking->fresh()->reserved_provider_id);
    }

    public function test_the_impact_check_sees_a_booking_committed_while_it_waited(): void
    {
        $service = $this->service();
        $provider = $service->providers()->sole();
        DB::beginTransaction();
        ServiceProvider::query()->whereKey($provider->id)->lockForUpdate()->first();
        $results = $this->race([['op' => 'leave', 'provider' => $provider->id, 'actor' => $provider->user_id]], function () use ($service, $provider) {
            $this->waitForQuery('service_providers');
            $this->confirmedBooking($service, $provider);
            DB::commit();
        });
        $this->assertSame(['refused', 1], [$results[0]['result'], $results[0]['affected']]);
        $this->assertDatabaseCount('availability_blocks', 0);
    }

    public function test_concurrent_availability_changes_of_everyone_and_of_providers_do_not_deadlock(): void
    {
        [$service, $first, $second, $admin] = $this->administration();
        // Bookings of other days: each check really reads availability.
        foreach ([$first, $second] as $provider) {
            $this->confirmedBooking($service, $provider, ['starts_at' => '2026-12-13 07:00:00', 'ends_at' => '2026-12-13 08:00:00']);
        }
        $deadlocks = fn () => (int) DB::selectOne("show global status like 'Innodb_deadlocks'")->Value;
        $before = $deadlocks();
        $results = $this->race([
            ['op' => 'closure', 'actor' => $admin],
            ['op' => 'leave', 'provider' => $first->id, 'actor' => $first->user_id],
            ['op' => 'leave', 'provider' => $second->id, 'actor' => $second->user_id],
        ]);
        $this->assertSame(['ok', 'ok', 'ok'], array_column($results, 'result'));
        $this->assertSame($before, $deadlocks(), 'No write needed a deadlock retry.');
    }

    public function test_suspending_or_withdrawing_while_the_booking_changes_never_leaves_it_unlisted(): void
    {
        [$service, $first, $second, $admin] = $this->administration();
        $booking = $this->confirmedBooking($service, $first);
        $other = User::factory()->admin()->create()->id;
        $this->race([
            ['op' => 'assign', 'booking' => $booking->id, 'provider' => $second->id, 'actor' => $admin],
            ['op' => 'suspend', 'user' => $second->user_id],
        ]);
        $listed = fn () => Booking::query()->needsAttention(CarbonImmutable::now('UTC'))->exists();
        $this->assertSame($booking->fresh()->reserved_provider_id === $second->id, $listed());

        $this->race([
            ['op' => 'reschedule', 'booking' => $booking->id, 'time' => '10:00', 'actor' => $admin],
            ['op' => 'withdraw', 'service' => $service->id, 'actor' => $other],
        ]);
        $this->assertFalse($service->fresh()->supports_remote);
        $this->assertTrue($listed());
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_the_impact_comparison_sees_what_was_committed_while_it_waited(): void
    {
        $service = $this->service();
        $provider = $service->providers()->sole();
        $outside = $this->confirmedBooking($service, $provider, ['starts_at' => '2026-12-06 15:00:00', 'ends_at' => '2026-12-06 16:00:00']);
        DB::beginTransaction();
        ServiceProvider::query()->whereKey($provider->id)->lockForUpdate()->first();
        $results = $this->race([['op' => 'leave', 'provider' => $provider->id, 'actor' => $provider->user_id]], function () use ($outside) {
            $this->waitForQuery('service_providers');
            $outside->forceFill(['starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00'])->save();
            DB::commit();
        });
        $this->assertSame(['refused', 1], [$results[0]['result'], $results[0]['affected']]);
    }

    public function test_rescheduling_and_a_hold_cannot_both_take_the_last_capacity(): void
    {
        $service = $this->service();
        $booking = $this->confirmedBooking($service, $service->providers()->sole());
        $results = $this->race([
            ['op' => 'reschedule', 'booking' => $booking->id, 'time' => '10:00', 'actor' => User::factory()->admin()->create()->id],
            ['op' => 'hold', 'service' => $service->id, 'time' => '10:00', 'phone' => '966551234568', 'journey' => str_repeat('b', 40)],
        ]);
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($results, 'result'));
        $this->assertSame(1, Booking::query()->where('starts_at', '2026-12-06 10:00:00')->count());
    }

    public function test_cancelling_and_rescheduling_one_booking_leave_a_consistent_result(): void
    {
        $service = $this->service();
        $booking = $this->confirmedBooking($service, $service->providers()->sole());
        $actors = User::factory()->admin()->count(2)->create()->modelKeys();
        [$cancel] = $this->race([
            ['op' => 'cancel', 'booking' => $booking->id, 'actor' => $actors[0]],
            ['op' => 'reschedule', 'booking' => $booking->id, 'time' => '10:00', 'actor' => $actors[1]],
        ]);
        $this->assertSame('ok', $cancel['result'], 'Cancelling wins before or after the move.');
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(DB::table('audit_logs')->where('subject_type', 'booking')->count(), DB::table('booking_events')->count());
    }

    public function test_setting_a_meeting_link_while_cancelling_never_leaves_a_link_on_a_cancelled_booking(): void
    {
        $service = $this->service();
        $booking = $this->confirmedBooking($service, $service->providers()->sole());
        $actors = User::factory()->admin()->count(2)->create()->modelKeys();
        [$link, $cancel] = $this->race([
            ['op' => 'link', 'booking' => $booking->id, 'actor' => $actors[0]],
            ['op' => 'cancel', 'booking' => $booking->id, 'actor' => $actors[1]],
        ]);
        $this->assertSame('ok', $cancel['result'], 'Cancelling wins before or after the link.');
        $this->assertContains($link['result'], ['ok', 'refused']);
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->assertSame(DB::table('audit_logs')->where('subject_type', 'booking')->count(), DB::table('booking_events')->count());
    }

    public function test_concurrent_resends_send_one_notice(): void
    {
        $service = $this->service();
        $booking = $this->confirmedBooking($service, $service->providers()->sole());
        $admin = User::factory()->admin()->create()->id;
        $results = $this->race(array_fill(0, 3, ['op' => 'resend', 'booking' => $booking->id, 'actor' => $admin]));
        $this->assertEqualsCanonicalizing(['ok', 'refused', 'refused'], array_column($results, 'result'));
        $this->assertSame(1, array_sum(array_column($results, 'notices')));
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
