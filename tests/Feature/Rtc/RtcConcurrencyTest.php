<?php

namespace Tests\Feature\Rtc;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcProvider;
use App\Services\Rtc\RtcRollbackGuard;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\FakeRtcProvider;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * Real row locks on the rtc_settings row (VER-DB-09; RTC05-V02, V03; V04-C04) and on the meeting
 * capacity (VER-DB-03, 04, 10): separate PHP processes on the isolated MariaDB test database, as
 * BookingConcurrencyTest does. Skipped on SQLite, which has no row locks.
 */
class RtcConcurrencyTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const JOURNEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** Slots every 15 minutes from now, so 07:15 UTC (after a 07:00 end and its buffer) is offered. */
    private const SLOTS = ['anis_booking.slot_interval' => 15, 'anis_booking.lead_minutes' => 0];

    private const PHONES = ['966551234561', '966551234562', '966551234563', '966551234564', '966551234565'];

    private array $workers = [];

    private array $files = [];

    private ?array $mediaKeys = null;

    private ?FakeRtcProvider $localMedia = null;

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

    // --- Capacity: VER-DB-03, 04, 10 (F-03) -------------------------------------------------

    /** A confirmed booking at 06:00-07:00 UTC whose meeting room is live, generation 1. */
    private function liveMeeting(): Booking
    {
        $booking = Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->service->providers()->sole()->id, 'status' => 'confirmed', 'confirmed_at' => now(),
            'reference' => 'ANS-RTCMEET1', 'assigned_at' => now(), 'is_demo' => true, 'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 07:00:00',
            'duration_minutes' => 60, 'buffer_minutes' => 10,
        ]);
        BookingRtcSession::factory()->create(['booking_id' => $booking->id, 'status' => 'live', 'room_created_at' => now()]);

        return $booking;
    }

    private function extended(): bool
    {
        return BookingRtcSession::query()->sole()->extended_seconds > 0;
    }

    /** Keys for this test only, shared with the workers, and the media room of every live meeting. */
    private function media(array $participants = []): array
    {
        $this->mediaKeys ??= ['secret' => Str::random(48), 'deadline_key' => Str::random(48)];

        return $this->mediaKeys + [
            'rooms' => BookingRtcSession::query()->where('status', 'live')->get()->map->mediaRoom()->all(),
            'participants' => $participants,
        ];
    }

    /** The real extension service (B7) in a worker, by the assigned provider, in the final five minutes. */
    private function extendSpec(Booking $meeting, int $minutes = 15): array
    {
        return ['op' => 'extend', 'booking' => $meeting->id, 'minutes' => $minutes, 'rtc' => true, 'now' => '2026-12-06 06:56:00',
            'actor' => ServiceProvider::query()->whereKey($meeting->reserved_provider_id)->value('user_id'), 'media' => $this->media()];
    }

    public function test_an_extension_and_a_hold_for_the_time_after_it_never_both_succeed(): void
    {
        $meeting = $this->liveMeeting();

        $results = $this->race([
            $this->extendSpec($meeting),
            ['op' => 'hold', 'service' => $this->service->id, 'time' => '07:15', 'config' => self::SLOTS],
        ]);

        $held = $results[1]['result'] === 'ok';
        $this->assertTrue($held xor $results[0]['value'] === 'extended', json_encode($results));
        $this->assertSame($held ? 'conflict' : 'slot', $held ? $results[0]['value'] : $results[1]['reason']);
        $this->assertSame(! $held, $this->extended());
        $this->assertSame($held ? 1 : 0, Booking::query()->where('status', 'held')->count());
    }

    public function test_an_extension_and_an_administrative_booking_never_both_succeed_in_repeated_runs(): void
    {
        $meeting = $this->liveMeeting();
        $winners = [];
        foreach (['07:15', '07:15', '07:15'] as $round => $time) {
            $results = $this->race([
                ['op' => 'staff', 'actor' => $this->admin->id, 'service' => $this->service->id, 'time' => $time, 'phone' => self::PHONES[$round], 'config' => self::SLOTS + ['anis_booking.demo_phones' => self::PHONES]],
                $this->extendSpec($meeting),
            ]);
            $created = $results[0]['result'] === 'ok';
            $this->assertTrue($created xor $results[1]['value'] === 'extended', json_encode($results));
            $this->assertSame($created ? 'conflict' : 'slot', $created ? $results[1]['value'] : $results[0]['reason']);
            $this->assertSame(! $created, $this->extended());
            $winners[] = $created ? 'booking' : 'extension';
            // The next round starts from the same state: no extension and no booking at 07:15.
            BookingRtcSession::query()->update(['effective_ends_at' => '2026-12-06 07:00:00', 'extended_seconds' => 0, 'extension_state' => null, 'extended_at' => null]);
            Booking::query()->where('starts_at', '2026-12-06 07:15:00')->update(['status' => 'cancelled']);
        }
        $this->assertCount(3, $winners);
    }

    public function test_a_confirmation_waiting_on_the_provider_lock_sees_an_extension_committed_meanwhile(): void
    {
        $meeting = $this->liveMeeting();
        $hold = $this->verifiedHold('07:15');
        // The extension's transaction: provider FOR UPDATE, then the extended end, not yet committed.
        DB::beginTransaction();
        DB::table('service_providers')->where('id', $meeting->reserved_provider_id)->lockForUpdate()->first();
        DB::table('booking_rtc_sessions')->update(['effective_ends_at' => '2026-12-06 07:15:00', 'extended_seconds' => 900, 'extension_state' => 'pending']);

        $results = $this->race([['op' => 'confirm', 'booking' => $hold->id, 'config' => self::SLOTS]], function () {
            $this->waitForQuery('service_providers');
            DB::commit();
        });

        // A plain read inside the confirmation could use a snapshot taken before the commit (F-03).
        $this->assertSame(['refused', 'slot'], [$results[0]['result'], $results[0]['reason']]);
        $this->assertSame('held', $hold->fresh()->status);
        $this->assertSame('2026-12-06 07:00:00', $meeting->fresh()->ends_at->toDateTimeString());
    }

    // --- B7 with the real service: VER-DB-02, 05, 06 -----------------------------------------------

    public function test_two_parallel_extensions_give_exactly_one(): void
    {
        $meeting = $this->liveMeeting();

        $results = $this->race([$this->extendSpec($meeting, 10), $this->extendSpec($meeting, 15)]);

        $this->assertEqualsCanonicalizing(['extended', 'already_extended'], array_column($results, 'value'), json_encode($results));
        $generation = BookingRtcSession::query()->sole();
        $this->assertSame(['confirmed', 1], [$generation->extension_state, DB::table('rtc_session_events')->where('event', 'extension_accepted')->count()]);
        $this->assertContains($generation->extended_seconds, [600, 900]);
    }

    public function test_an_extension_and_closing_the_booking_never_leave_an_extension_on_an_ended_meeting(): void
    {
        foreach ([1, 2, 3] as $round) {
            $meeting = $this->liveMeeting();
            $results = $this->race([
                $this->extendSpec($meeting),
                ['op' => 'close', 'booking' => $meeting->id, 'actor' => $this->admin->id, 'now' => '2026-12-06 06:56:00'],
            ]);

            $this->assertSame('ok', $results[1]['result'], json_encode($results));
            $generation = BookingRtcSession::query()->where('booking_id', $meeting->id)->sole();
            $this->assertSame('ending', $generation->status);
            // Either the extension came first and its time stays held, or the close came first and nothing was extended.
            $this->assertContains($results[0]['value'], ['extended', 'ended'], json_encode($results));
            $this->assertSame($results[0]['value'] === 'extended' ? 900 : 0, $generation->extended_seconds);
            $this->assertSame($results[0]['value'] === 'extended' ? 'confirmed' : null, $generation->extension_state);
            $this->assertNull($generation->capacity_released_at);
            $this->clearMeetings();
        }
    }

    public function test_extensions_bookings_and_holds_in_parallel_never_deadlock(): void
    {
        foreach ([0, 1, 2] as $round) {
            $meeting = $this->liveMeeting();
            $results = $this->race([
                $this->extendSpec($meeting, 10),
                ['op' => 'staff', 'actor' => $this->admin->id, 'service' => $this->service->id, 'time' => '07:15', 'phone' => self::PHONES[$round], 'config' => self::SLOTS + ['anis_booking.demo_phones' => self::PHONES]],
                ['op' => 'hold', 'service' => $this->service->id, 'time' => '11:00', 'phone' => self::PHONES[$round + 2], 'journey' => str_repeat((string) $round, 40), 'config' => self::SLOTS + ['anis_booking.demo_phones' => self::PHONES]],
                ['op' => 'close', 'booking' => $meeting->id, 'actor' => $this->admin->id, 'now' => '2026-12-06 06:56:00'],
            ]);

            // race() fails on any worker error, deadlocks included; every operation ends in a business outcome.
            $this->assertSame(['ok', 'ok'], [$results[2]['result'], $results[3]['result']], json_encode($results));
            $this->assertContains($results[0]['value'], ['extended', 'ended', 'conflict'], json_encode($results));
            $this->clearMeetings();
        }
    }

    /** The next round starts without the bookings and meetings of the previous one. */
    private function clearMeetings(): void
    {
        foreach (['rtc_session_events', 'rtc_join_grants', 'booking_rtc_sessions', 'booking_events'] as $table) {
            DB::table($table)->delete();
        }
        Booking::query()->delete();
    }

    // --- B6 and CT-01: exchange and activation races -------------------------------------------

    /** A joined grant of the live meeting, issued in this process with its own in-memory media server. */
    private function joined(Booking $meeting, User $user, string $session, string $nonce): array
    {
        $keys = $this->media();
        config([
            'anis_rtc.enabled' => true, 'anis_rtc.hosts' => ['anis' => 'anis.example.test', 'rtc' => 'rtc.example.test', 'turn' => 'turn.example.test'],
            'anis_rtc.livekit.api_key' => 'APItest', 'anis_rtc.livekit.api_secret' => $keys['secret'], 'anis_rtc.deadline_key' => $keys['deadline_key'],
        ]);
        $this->app->instance(RtcProvider::class, $this->localMedia ??= new FakeRtcProvider('APItest', $keys['secret']));
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:10:00', 'UTC'));

        return app(RtcJoin::class)->join($meeting->id, $user, $session, null, hash('sha256', $nonce));
    }

    public function test_one_exchange_code_sent_in_parallel_sets_one_cookie(): void
    {
        $meeting = $this->liveMeeting();
        $patient = User::factory()->patient()->create();
        $meeting->forceFill(['user_id' => $patient->id])->save();
        $nonce = str_repeat('ab', 32);
        $joined = $this->joined($meeting, $patient, 'session-one', $nonce);
        $spec = ['op' => 'rtc-exchange', 'rtc' => true, 'now' => '2026-12-06 06:10:05', 'join_id' => $joined['join_id'], 'code' => $joined['exchange']['code'], 'proof' => $nonce];

        $results = $this->race([$spec, $spec, $spec]);

        $this->assertSame(['ok'], array_values(array_filter(array_column($results, 'result'), fn ($result) => $result === 'ok')), json_encode($results));
        $this->assertSame(['not_found', 'not_found'], array_values(array_filter(array_map(fn ($result) => $result['reason'] ?? null, $results))));
        $this->assertSame(1, DB::table('rtc_session_events')->where('event', 'admission_issued')->count());
    }

    public function test_two_activations_of_the_same_role_leave_one_live_connection(): void
    {
        $meeting = $this->liveMeeting();
        $patient = User::factory()->patient()->create();
        $meeting->forceFill(['user_id' => $patient->id])->save();
        $first = $this->joined($meeting, $patient, 'session-one', str_repeat('01', 32));
        $second = $this->joined($meeting, $patient, 'session-two', str_repeat('02', 32));
        $generation = BookingRtcSession::query()->sole();
        $spec = fn (array $joined, string $session, string $sid) => ['op' => 'rtc-activate', 'rtc' => true, 'now' => '2026-12-06 06:10:05', 'actor' => $patient->id,
            'join_id' => $joined['join_id'], 'session' => $session, 'sid' => $sid,
            'media' => $this->media([[$generation->mediaRoom(), $generation->beneficiary_identity, $sid, $joined['join_id']]])];
        // The second join superseded the first grant before activation; restore it, as two tabs that both joined.
        RtcJoinGrant::query()->update(['revoked_at' => null, 'revoke_reason' => null]);

        $results = $this->race([$spec($first, 'session-one', 'PA_one'), $spec($second, 'session-two', 'PA_two')]);

        $this->assertContains('ok', array_column($results, 'result'), json_encode($results));
        $this->assertSame(1, RtcJoinGrant::query()->whereNotNull('live_key')->count(), json_encode($results));
    }

    // --- RTC-G2-OBS-03: the rollback's named lock ---------------------------------------------

    public function test_the_rollback_lock_is_released_when_its_process_fails_or_dies(): void
    {
        foreach ([true, false] as $fails) {
            $ready = sys_get_temp_dir().'/anis-rtc-lock-'.bin2hex(random_bytes(6));
            $start = $ready.'-start';
            $this->files = [...$this->files, $ready, $start, $ready.'-held'];
            touch($start);
            $process = proc_open([PHP_BINARY, base_path('tests/Support/booking-race-worker.php'), json_encode(['op' => 'rollback-lock-hold', 'mode' => 'demo', 'fail' => $fails, 'start' => $start, 'ready' => $ready])],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $this->assertIsResource($process);
            $deadline = microtime(true) + 20;
            while (! file_exists($ready.'-held') && microtime(true) < $deadline) {
                clearstatcache();
                usleep(10000);
            }
            $this->assertFileExists($ready.'-held');
            if (! $fails) {
                $this->assertTrue(RtcRollbackGuard::inProgress());
                // A lost connection: the process is killed while it holds the lock.
                proc_terminate($process);
            }
            $output = stream_get_contents($pipes[1]);
            proc_close($process);
            if ($fails) {
                $this->assertStringContainsString('Simulated failure', $output);
            }
            $deadline = microtime(true) + 10;
            while (RtcRollbackGuard::inProgress() && microtime(true) < $deadline) {
                usleep(50000);
            }
            $this->assertFalse(RtcRollbackGuard::inProgress(), $fails ? 'A failed rollback left its lock held.' : 'A killed rollback left its lock held.');
        }
        // Recovery needs nothing more: the setting can change again.
        $after = $this->race([['op' => 'meeting-channel', 'actor' => $this->admin->id, 'to' => 'rtc', 'expected' => 'link']]);
        $this->assertSame(['ok', 'rtc'], [$after[0]['result'], $after[0]['value']]);
    }

    // --- V02: confirmations and changes under load -------------------------------------------

    public function test_many_confirmations_and_two_changes_in_parallel_stay_consistent(): void
    {
        $other = User::factory()->admin()->create();
        $holds = [];
        foreach (['06:00', '07:30', '09:00', '10:30', '12:00'] as $i => $time) {
            $holds[] = $this->verifiedHold($time, self::PHONES[$i]);
        }

        $results = $this->race([
            ...array_map(fn (Booking $hold) => ['op' => 'confirm', 'booking' => $hold->id, 'phone' => $hold->phone, 'rtc' => true, 'config' => ['anis_booking.demo_phones' => self::PHONES]], $holds),
            ['op' => 'meeting-channel', 'actor' => $this->admin->id, 'to' => 'rtc', 'expected' => 'link'],
            ['op' => 'meeting-channel', 'actor' => $other->id, 'to' => 'link', 'expected' => 'rtc'],
        ]);

        $this->assertSame(array_fill(0, 5, 'ok'), array_column(array_slice($results, 0, 5), 'result'), json_encode($results));
        foreach ($holds as $hold) {
            $this->assertSame('confirmed', $hold->fresh()->status);
            $this->assertLessThanOrEqual(1, BookingRtcSession::query()->where('booking_id', $hold->id)->count());
        }
        // Each change either committed with its audit entry or was refused as stale; the value
        // follows the committed changes in order.
        $changed = array_values(array_filter(array_slice($results, 5), fn ($result) => $result['result'] === 'ok'));
        foreach (array_slice($results, 5) as $result) {
            $this->assertTrue($result['result'] === 'ok' || $result['reason'] === 'stale', json_encode($result));
        }
        $audits = AuditLog::query()->where('action', AuditAction::MeetingChannelChanged)->orderBy('id')->get();
        $this->assertCount(count($changed), $audits);
        $this->assertSame($audits->isEmpty() ? 'link' : $audits->last()->changes['default_channel']['new'], DB::table('rtc_settings')->value('default_channel'));
        $this->assertSame(1, DB::table('rtc_settings')->count());
        $this->assertSame(0, BookingRtcSession::query()->where('status', '<>', 'provisioned')->count());
    }

    // --- V04-C04: the setting during a rollback ------------------------------------------------

    public function test_during_a_rollback_the_setting_cannot_change_and_a_second_rollback_is_refused(): void
    {
        $hold = $this->verifiedHold('07:00');
        // This connection runs the rollback: its first check passed and holds the rollback lock.
        RtcRollbackGuard::assertRollbackAllowed();

        $results = $this->race([
            ['op' => 'meeting-channel', 'actor' => $this->admin->id, 'to' => 'rtc', 'expected' => 'link'],
            ['op' => 'rtc-rollback'],
            // A process with RTC_ENABLED true from an older configuration.
            ['op' => 'confirm', 'booking' => $hold->id, 'rtc' => true],
        ]);

        $this->assertSame(['refused', 'setting_unavailable'], [$results[0]['result'], $results[0]['reason']]);
        $this->assertSame(['ok', 'rollback_refused'], [$results[1]['result'], $results[1]['value']]);
        $this->assertSame('ok', $results[2]['result']);
        $this->assertFalse($this->pinned($hold));
        $this->assertSame(['link'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::MeetingChannelChanged)->count());
        foreach (RtcRollbackGuard::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }

        // The rollback ends (or its connection closes): changes are accepted again.
        RtcRollbackGuard::release();
        $after = $this->race([['op' => 'meeting-channel', 'actor' => $this->admin->id, 'to' => 'rtc', 'expected' => 'link']]);
        $this->assertSame(['ok', 'rtc'], [$after[0]['result'], $after[0]['value']]);
    }

    public function test_a_rollback_waiting_on_a_change_to_rtc_refuses_and_drops_nothing(): void
    {
        // A change to "rtc" in progress: the row is held FOR UPDATE and not yet committed.
        $this->holdSettingRow(exclusive: true, value: 'rtc');

        $results = $this->race([['op' => 'rtc-rollback']], function () {
            $this->waitForQuery('`rtc_settings` for update');
            DB::commit();
        });

        $this->assertSame(['ok', 'rollback_refused'], [$results[0]['result'], $results[0]['value']]);
        foreach (RtcRollbackGuard::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertFalse(RtcRollbackGuard::inProgress());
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
