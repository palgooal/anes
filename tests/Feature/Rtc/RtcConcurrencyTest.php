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
use App\Services\Booking\BookingAdmin;
use App\Services\Rtc\LiveKitProvider;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcProvider;
use App\Services\Rtc\RtcRollbackGuard;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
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

    /** VER-DB-01: after a reschedule, the provider's and the beneficiary's first joins in parallel provision one new generation. */
    public function test_two_first_joins_after_a_reschedule_provision_one_new_generation(): void
    {
        $provider = $this->service->providers()->sole();
        $patient = User::factory()->patient()->create();
        $hosts = ['anis_rtc.hosts' => ['anis' => 'anis.example.test', 'rtc' => 'rtc.example.test', 'turn' => 'turn.example.test']];
        foreach ([1, 2, 3] as $round) {
            $booking = Booking::factory()->create([
                'service_id' => $this->service->id, 'reserved_provider_id' => $provider->id, 'user_id' => $patient->id, 'status' => 'confirmed', 'confirmed_at' => now(),
                'assigned_at' => now(), 'reference' => 'ANS-ENSURE0'.$round, 'is_demo' => true, 'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 07:00:00',
                'duration_minutes' => 60, 'buffer_minutes' => 10,
            ]);
            BookingRtcSession::factory()->ended('rescheduled')->create(['booking_id' => $booking->id]);
            $join = fn (int $actor) => ['op' => 'rtc-join', 'booking' => $booking->id, 'actor' => $actor, 'rtc' => true, 'now' => '2026-12-06 06:00:10', 'media' => $this->media(), 'config' => $hosts];

            $results = $this->race([$join($provider->user_id), $join($patient->id)]);

            $this->assertSame(['ok', 'ok'], array_column($results, 'result'), json_encode($results));
            $this->assertEqualsCanonicalizing(['provider', 'beneficiary'], array_column($results, 'value'));
            $generations = BookingRtcSession::query()->where('booking_id', $booking->id)->orderBy('generation')->get();
            $this->assertSame([1, 2], $generations->pluck('generation')->all());
            $this->assertSame(['ended', 'live'], $generations->pluck('status')->all());
            $this->assertSame(2, DB::table('rtc_join_grants')->where('booking_rtc_session_id', $generations[1]->id)->count());
            $this->clearMeetings();
        }
    }

    // --- B9: enforcer and webhooks (VER-BE-13, 16 with real row locks) -------------------------

    public function test_several_enforcers_at_once_end_a_meeting_once(): void
    {
        $this->liveMeeting();
        $spec = ['op' => 'rtc-enforce', 'rtc' => true, 'now' => '2026-12-06 07:00:00', 'media' => $this->media()];

        $results = $this->race([$spec, $spec, $spec]);

        $this->assertSame(['ok', 'ok', 'ok'], array_column($results, 'result'), json_encode($results));
        $this->assertSame('ended', BookingRtcSession::query()->sole()->status);
        $this->assertSame([1, 1], [DB::table('rtc_session_events')->where('event', 'end_claimed')->count(), DB::table('rtc_session_events')->where('event', 'end_verified')->count()]);
        $this->assertSame(1, array_sum(array_map(fn ($result) => $result['value']['claimed'], $results)));
    }

    public function test_the_enforcer_and_closing_the_booking_at_the_deadline_claim_the_end_once(): void
    {
        foreach ([1, 2, 3] as $round) {
            $meeting = $this->liveMeeting();
            $results = $this->race([
                ['op' => 'rtc-enforce', 'rtc' => true, 'now' => '2026-12-06 07:00:00', 'media' => $this->media()],
                ['op' => 'close', 'booking' => $meeting->id, 'actor' => $this->admin->id, 'rtc' => true, 'now' => '2026-12-06 07:00:00'],
            ]);

            $this->assertSame(['ok', 'ok'], array_column($results, 'result'), json_encode($results));
            $claims = DB::table('rtc_session_events')->where('event', 'end_claimed')->pluck('detail')->map(fn ($detail) => json_decode($detail, true)['reason'])->all();
            $this->assertCount(1, $claims, json_encode($results));
            $this->assertContains($claims[0], ['deadline', 'closed']);
            $generation = BookingRtcSession::query()->sole();
            $this->assertContains($generation->status, ['ending', 'ended']);
            $this->assertSame($generation->status === 'ended', $generation->capacity_released_at !== null);
            $this->clearMeetings();
        }
    }

    public function test_one_webhook_delivered_in_parallel_is_stored_once(): void
    {
        $this->liveMeeting();
        $media = $this->media();
        $body = json_encode(['id' => 'EV_race01', 'event' => 'participant_left', 'createdAt' => time(), 'room' => ['name' => BookingRtcSession::query()->sole()->mediaRoom()]]);
        $encode = fn (array $part) => LiveKitProvider::base64Url(json_encode($part));
        $head = $encode(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$encode(['iss' => 'APItest', 'exp' => time() + 120, 'sha256' => base64_encode(hash('sha256', $body, true))]);
        $spec = ['op' => 'rtc-webhook', 'rtc' => true, 'media' => $media, 'body' => $body,
            'authorization' => $head.'.'.LiveKitProvider::base64Url(hash_hmac('sha256', $head, $media['secret'], true))];

        $results = $this->race([$spec, $spec, $spec]);

        $this->assertEqualsCanonicalizing(['stored', 'duplicate', 'duplicate'], array_column($results, 'value'), json_encode($results));
        $this->assertSame(1, DB::table('rtc_session_events')->where('external_id', 'EV_race01')->count());
    }

    // --- B10: the switch to the external link against a join (VER-DB-11, N-04-C04) ------------

    public function test_a_switch_to_the_link_and_a_join_in_parallel_never_leave_a_grant_after_the_claim(): void
    {
        $provider = $this->service->providers()->sole();
        $hosts = ['anis_rtc.hosts' => ['anis' => 'anis.example.test', 'rtc' => 'rtc.example.test', 'turn' => 'turn.example.test']];
        $outcomes = [];
        foreach ([1, 2, 3, 4, 5, 6] as $round) {
            $booking = Booking::factory()->create([
                'service_id' => $this->service->id, 'reserved_provider_id' => $provider->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'assigned_at' => now(),
                'reference' => 'ANS-SWITCH0'.$round, 'is_demo' => true, 'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 07:00:00',
                'duration_minutes' => 60, 'buffer_minutes' => 10,
            ]);
            BookingRtcSession::factory()->create(['booking_id' => $booking->id]);
            $results = $this->race([
                ['op' => 'rtc-join', 'booking' => $booking->id, 'actor' => $provider->user_id, 'rtc' => true, 'now' => '2026-12-06 06:00:10', 'media' => $this->media(), 'config' => $hosts],
                ['op' => 'rtc-switch', 'booking' => $booking->id, 'actor' => $this->admin->id, 'rtc' => true, 'now' => '2026-12-06 06:00:10', 'media' => $this->media()],
            ]);

            $this->assertSame('ok', $results[1]['result'], json_encode($results));
            $this->assertSame('claimed', $results[1]['value'], json_encode($results));
            $joined = $results[0]['result'] === 'ok';
            $outcomes[] = $joined ? 'joined-then-claimed' : $results[0]['reason'];
            if (! $joined) {
                $this->assertContains($results[0]['reason'], ['switched_to_link', 'media_unavailable'], json_encode($results));
            }
            $generation = BookingRtcSession::query()->where('booking_id', $booking->id)->sole();
            $this->assertSame(['ending', 'switched_to_link'], [$generation->status, $generation->end_reason]);
            // Whatever the order, no grant of this booking survives the claim.
            $this->assertSame(0, DB::table('rtc_join_grants')->where('booking_rtc_session_id', $generation->id)->whereNull('revoked_at')->count(), json_encode($results));
            $this->assertSame(1, AuditLog::query()->where('action', AuditAction::MeetingSwitchedToLink)->where('subject_id', $booking->id)->count());
            $this->clearMeetings();
        }
        fwrite(STDERR, 'VER-DB-11 outcomes: '.implode(', ', $outcomes).PHP_EOL);
    }

    /**
     * The interleaving that lost the switch's claim, made deterministic: the join's first
     * transaction has passed, the switch claims and holds its locks, the join's second transaction
     * takes its snapshot and then waits on the rows the switch holds. The pause is in the fake media server
     * between the two transactions; ANIS code runs unchanged.
     */
    public function test_a_join_whose_second_transaction_waits_behind_the_switch_sees_its_claim(): void
    {
        $provider = $this->service->providers()->sole();
        $booking = Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $provider->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'assigned_at' => now(),
            'reference' => 'ANS-SWITCHDT', 'is_demo' => true, 'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 07:00:00',
            'duration_minutes' => 60, 'buffer_minutes' => 10,
        ]);
        BookingRtcSession::factory()->create(['booking_id' => $booking->id]);
        $pause = sys_get_temp_dir().'/anis-rtc-pause-'.bin2hex(random_bytes(6));
        $this->files = [...$this->files, $pause.'-paused', $pause.'-resume'];
        $hosts = ['anis' => 'anis.example.test', 'rtc' => 'rtc.example.test', 'turn' => 'turn.example.test'];
        config(['anis_rtc.enabled' => true, 'anis_rtc.hosts' => $hosts]);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:00:10', 'UTC'));

        $results = $this->race([
            ['op' => 'rtc-join', 'booking' => $booking->id, 'actor' => $provider->user_id, 'rtc' => true, 'now' => '2026-12-06 06:00:10',
                'media' => $this->media() + ['pause' => $pause], 'config' => ['anis_rtc.hosts' => $hosts]],
        ], function () use ($booking, $pause) {
            // 1. The join's first transaction is done; it waits in the media call.
            $deadline = microtime(true) + 20;
            while (! file_exists($pause.'-paused') && microtime(true) < $deadline) {
                clearstatcache();
                usleep(10000);
            }
            $this->assertFileExists($pause.'-paused');
            $this->assertSame('provisioned', BookingRtcSession::query()->where('booking_id', $booking->id)->sole()->status);
            // 2. The real switch claims the meeting and keeps its locks: its commit is held back.
            DB::beginTransaction();
            $this->assertSame('claimed', app(BookingAdmin::class)->switchToLink($this->admin, $booking->id, 'Deterministic interleaving test', true));
            // 3. The join's second transaction starts.
            touch($pause.'-resume');
            // Its snapshot is already taken by the plain read of the booking (RtcAccess::lockParticipants);
            // it now waits on the first row the switch holds.
            $this->waitForQuery('from `users`%lock in share mode');
            // 4. The claim commits while the join waits.
            DB::commit();
        });

        $this->assertSame(['refused', 'switched_to_link'], [$results[0]['result'], $results[0]['reason'] ?? null], json_encode($results));
        $generation = BookingRtcSession::query()->where('booking_id', $booking->id)->sole();
        $this->assertSame(['ending', 'switched_to_link'], [$generation->status, $generation->end_reason]);
        $this->assertSame(0, DB::table('rtc_join_grants')->where('booking_rtc_session_id', $generation->id)->count());
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::MeetingSwitchedToLink)->where('subject_id', $booking->id)->count());
    }

    // --- RTC-G2-OBS-01: a join racing a reschedule or a reassignment across starts_at ----------

    public function test_a_join_and_a_booking_change_across_the_start_never_leave_a_room_on_moved_capacity(): void
    {
        $first = $this->service->providers()->sole();
        $second = ServiceProvider::factory()->create();
        $this->service->providers()->attach($second);
        app(AvailabilityService::class)->createRule($this->admin, $second, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
        $hosts = ['anis_rtc.hosts' => ['anis' => 'anis.example.test', 'rtc' => 'rtc.example.test', 'turn' => 'turn.example.test']];
        // Each process's clock starts shortly before starts_at and runs, so the start is crossed during
        // the race; the distance varies by round so that both orders occur.
        $outcomes = [];
        foreach (['05:59:59.000', '05:59:59.500', '05:59:59.700', '05:59:59.800', '05:59:59.850', '05:59:59.900', '05:59:59.950', '05:59:59.980'] as $round => $time) {
            $change = $round % 2 === 0 ? 'reschedule' : 'assign';
            $clock = '2026-12-06 '.$time;
            $booking = Booking::factory()->create([
                'service_id' => $this->service->id, 'reserved_provider_id' => $first->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'assigned_at' => now(),
                'reference' => 'ANS-OBSRACE'.$round, 'is_demo' => true, 'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 07:00:00',
                'duration_minutes' => 60, 'buffer_minutes' => 10,
            ]);
            BookingRtcSession::factory()->create(['booking_id' => $booking->id]);
            $results = $this->race([
                ['op' => 'rtc-join', 'booking' => $booking->id, 'actor' => $first->user_id, 'rtc' => true, 'clock' => $clock, 'media' => $this->media(), 'config' => $hosts],
                $change === 'reschedule'
                    ? ['op' => 'reschedule', 'booking' => $booking->id, 'actor' => $this->admin->id, 'time' => '10:00', 'exception' => true, 'reason' => 'Race test reason', 'rtc' => true, 'clock' => $clock, 'config' => self::SLOTS]
                    : ['op' => 'assign', 'booking' => $booking->id, 'actor' => $this->admin->id, 'provider' => $second->id, 'rtc' => true, 'clock' => $clock],
            ]);

            $joined = $results[0]['result'] === 'ok';
            $changed = $results[1]['result'] === 'ok';
            $outcomes[] = $change.':'.($joined ? 'joined' : $results[0]['reason']).'/'.($changed ? 'changed' : $results[1]['reason']);
            $this->assertFalse($joined && $changed, json_encode($results));
            $generations = BookingRtcSession::query()->where('booking_id', $booking->id)->get();
            if ($changed) {
                // The change came first: no grant was ever issued and no generation of it has a room.
                $this->assertSame(0, DB::table('rtc_join_grants')->count(), json_encode($results));
                $this->assertSame([], $generations->whereIn('status', ['live', 'ending'])->all());
                $this->assertContains($results[0]['reason'], ['too_early', 'media_unavailable', 'not_found', 'ended'], json_encode($results));
            }
            if ($joined) {
                // The join came first: the change was refused, so the meeting keeps its time and provider.
                $this->assertSame('started', $results[1]['reason'], json_encode($results));
                $this->assertSame(['2026-12-06 06:00:00', $first->id], [$booking->fresh()->starts_at->toDateTimeString(), $booking->fresh()->reserved_provider_id]);
                $this->assertSame(['live'], $generations->pluck('status')->all());
            }
            $this->clearMeetings();
        }
        fwrite(STDERR, 'OBS-01 race outcomes: '.implode(', ', $outcomes).PHP_EOL);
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

    public function test_a_rollback_that_fails_between_two_drops_is_recovered_by_migrate_with_nothing_lost(): void
    {
        $setting = DB::table('rtc_settings')->first(['default_channel', 'updated_at']);
        // Another session reads rtc_join_grants in an open transaction: it holds that table's
        // metadata lock, so the rollback's second drop waits, then fails for real.
        DB::beginTransaction();
        DB::table('rtc_join_grants')->first();

        $results = $this->race([['op' => 'rtc-rollback-interrupted']], fn () => $this->waitForQuery('rtc_join_grants`'));
        DB::rollBack();

        $this->assertSame('failed:lock_wait_timeout', $results[0]['value']);
        // The first drop was committed; the later tables are in place; the lock went with the process.
        $this->assertSame([false, true, true, true], array_map(fn (string $table) => Schema::hasTable($table), RtcRollbackGuard::TABLES));
        $this->assertFalse(RtcRollbackGuard::inProgress());
        $this->assertEquals($setting, DB::table('rtc_settings')->first(['default_channel', 'updated_at']));

        // Recovery: migrate restores the schema, and the next rollback, and the migrate after it, run in full.
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame([true, true, true, true], array_map(fn (string $table) => Schema::hasTable($table), RtcRollbackGuard::TABLES));
        $this->assertSame('rolled_back', $this->race([['op' => 'rtc-rollback']])[0]['value']);
        $this->assertSame([false, false, false, false], array_map(fn (string $table) => Schema::hasTable($table), RtcRollbackGuard::TABLES));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame(['link'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertFalse(RtcRollbackGuard::inProgress());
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

    /**
     * V02, the deadlock clause: a real deadlock, reported by MariaDB, against a setting change.
     * The change takes the actor's account shared and then waits on the setting row this test
     * holds; this test then asks for the actor's account exclusively, which closes the cycle.
     * This test's transaction has modified many rows, so MariaDB rolls the change back as the
     * victim; the change's transaction is retried whole and records its outcome once.
     */
    public function test_a_real_deadlock_rolls_the_change_back_whole_and_its_retry_records_one_outcome(): void
    {
        Service::factory()->count(60)->create();
        $deadlocks = fn (): int => (int) DB::selectOne("SHOW GLOBAL STATUS LIKE 'Innodb_deadlocks'")->Value;
        $before = $deadlocks();
        DB::beginTransaction();
        DB::table('services')->update(['updated_at' => now()]);
        DB::table('rtc_settings')->lockForUpdate()->get();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 8');
        $tookAccount = null;

        $results = $this->race([['op' => 'meeting-channel', 'actor' => $this->admin->id, 'to' => 'rtc', 'expected' => 'link']], function () use (&$tookAccount) {
            $this->waitForQuery('`rtc_settings`%for update');
            $started = microtime(true);
            DB::table('users')->where('id', $this->admin->id)->lockForUpdate()->first();
            $tookAccount = microtime(true) - $started;
            // No change and no audit entry of the victim remains while this transaction is open.
            $this->assertSame(0, AuditLog::query()->where('action', AuditAction::MeetingChannelChanged)->count());
            DB::commit();
        });

        $this->assertSame(1, $deadlocks() - $before, 'MariaDB reported one deadlock.');
        $this->assertLessThan(5, $tookAccount, 'The account lock came from the deadlock victim\'s rollback, not a lock-wait timeout.');
        $this->assertSame(['ok', 'rtc'], [$results[0]['result'], $results[0]['value'] ?? null], json_encode($results));
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::MeetingChannelChanged)->count());
        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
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
        // The start signal carries its own moment, for workers that run a clock from it.
        file_put_contents($start.'-tmp', sprintf('%.6F', microtime(true)));
        rename($start.'-tmp', $start);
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
