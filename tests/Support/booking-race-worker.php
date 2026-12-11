<?php

use App\MeetingChannel;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\BookingConfirmationNotification;
use App\Services\Availability\AvailabilityRefused;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use App\Services\Catalog\ServiceManager;
use App\Services\Rtc\RtcActivation;
use App\Services\Rtc\RtcAdmissionExchange;
use App\Services\Rtc\RtcChannelSetting;
use App\Services\Rtc\RtcEnforcer;
use App\Services\Rtc\RtcExtension;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcProvider;
use App\Services\Rtc\RtcRefused;
use App\Services\Rtc\RtcRollbackGuard;
use App\Services\Rtc\RtcSettingRefused;
use App\Services\Rtc\RtcWebhook;
use App\Services\Sessions\SessionResultRefused;
use App\Services\Sessions\SessionResults;
use App\SessionOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\FakeRtcProvider;
use Tests\Support\TestDatabaseGuard;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    TestDatabaseGuard::assertSafe($app);
    if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
        throw new RuntimeException('The worker requires an isolated InnoDB test database.');
    }
    Http::preventStrayRequests();
    Notification::fake();
    $spec = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
    CarbonImmutable::setTestNow(CarbonImmutable::parse($spec['now'] ?? '2026-12-01 06:00:00', 'UTC'));
    config(['anis_booking.live_approved' => true, 'anis_booking.mode' => $spec['mode'], 'anis_booking.demo_phones' => $spec['mode'] === 'demo' ? ['966551234567', '966551234568'] : []]);
    config(['services_catalog.in_person_enabled' => $spec['op'] === 'withdraw']);
    // RTC-06: the technical switch of integrated meetings, off unless the spec turns it on.
    config(['anis_rtc.enabled' => (bool) ($spec['rtc'] ?? false)]);
    // Further booking settings a race needs, such as a 15-minute slot interval.
    config($spec['config'] ?? []);
    // RTC-06 B6/B7: the test's keys and an in-memory media server holding the rooms and
    // connections the spec lists. Each worker has its own; no real media server is involved.
    if (isset($spec['media'])) {
        config(['anis_rtc.livekit.api_key' => 'APItest', 'anis_rtc.livekit.api_secret' => $spec['media']['secret'], 'anis_rtc.deadline_key' => $spec['media']['deadline_key']]);
        $media = new FakeRtcProvider('APItest', $spec['media']['secret']);
        foreach ($spec['media']['rooms'] ?? [] as $room) {
            $media->rooms[$room] = ['metadata' => '', 'participants' => []];
        }
        foreach ($spec['media']['participants'] ?? [] as [$room, $identity, $sid, $joinId]) {
            $media->connect($room, $identity, $sid, $joinId);
        }
        $media->pauseOnCreate = $spec['media']['pause'] ?? null;
        $app->instance(RtcProvider::class, $media);
    }
    DB::connection()->getPdo();
    file_put_contents($spec['ready'], 'ready');
    $deadline = microtime(true) + 30;
    while (! file_exists($spec['start'])) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('No race start signal.');
        }
        usleep(10000);
    }
    // A clock that runs from the spec's "clock" when the race starts (the start file holds that
    // moment), so a time boundary such as starts_at is crossed during the race itself.
    if (isset($spec['clock'])) {
        clearstatcache();
        $origin = (float) file_get_contents($spec['start']);
        $base = CarbonImmutable::parse($spec['clock'], 'UTC');
        CarbonImmutable::setTestNow(fn () => $base->addMicroseconds((int) round((microtime(true) - $origin) * 1_000_000)));
    }
    $engine = $app->make(BookingService::class);
    $phone = $spec['phone'] ?? '966551234567';
    $journey = $spec['journey'] ?? str_repeat('a', 40);
    $admin = fn () => $app->make(BookingAdmin::class);
    $actor = fn () => User::query()->findOrFail($spec['actor']);
    $block = ['shape' => 'days', 'start_date' => '2026-12-06', 'end_date' => '2026-12-06', 'reason' => 'Race test closure'];
    $at = fn () => CarbonImmutable::parse('2026-12-06 '.$spec['time'], 'UTC');
    $result = match ($spec['op']) {
        'assign' => $admin()->assign($actor(), $spec['booking'], $spec['provider'])->id,
        'reschedule' => $admin()->reschedule($actor(), $spec['booking'], $at(), false, (bool) ($spec['exception'] ?? false), $spec['reason'] ?? null)->id,
        'cancel' => $admin()->cancel($actor(), $spec['booking'], 'Race test reason')->id,
        'resend' => $admin()->resendConfirmation($actor(), $spec['booking'])->id,
        'link' => $admin()->setMeetingLink($actor(), $spec['booking'], 'https://meet.example.test/race')->id,
        'leave' => $app->make(AvailabilityService::class)->createBlock($actor(), ServiceProvider::query()->findOrFail($spec['provider']), $block)->id,
        'closure' => $app->make(AvailabilityService::class)->createBlock($actor(), null, $block)->id,
        'suspend' => User::query()->whereKey($spec['user'])->update(['status' => 'suspended']),
        'withdraw' => $app->make(ServiceManager::class)->update($actor(), Service::query()->findOrFail($spec['service']), [
            'name' => 'Race service', 'description' => 'Race test description', 'duration_minutes' => 60, 'supports_remote' => false, 'supports_in_person' => true,
        ])->id,
        'claim' => $engine->claim($actor(), 'ANS-AAAAAAAA'),
        'hold' => $engine->hold($spec['service'], CarbonImmutable::parse('2026-12-06 '.($spec['time'] ?? '07:00'), 'UTC'), [
            'phone' => $phone, 'name' => 'Race test', 'email' => 'race@example.test', 'city' => 'Test city',
            'hospital' => 'Test hospital', 'age' => 30, 'gender' => 'male',
        ], $journey)->id,
        'staff' => $admin()->createForBeneficiary($actor(), $spec['service'], CarbonImmutable::parse('2026-12-06 '.($spec['time'] ?? '07:00'), 'UTC'), [
            'phone' => $phone, 'name' => 'Race test', 'email' => '', 'city' => 'Test city',
            'hospital' => 'Test hospital', 'age' => 30, 'gender' => 'male',
        ], true)->reference,
        'result' => $app->make(SessionResults::class)->record($actor(), $spec['booking'], SessionOutcome::Completed, null, 'Race note')->id,
        'approve' => $app->make(SessionResults::class)->approve($actor(), $spec['review'], 'Race decision')->id,
        'send' => $engine->sendCode($spec['booking'], $phone, $journey),
        'confirm' => $engine->confirm($spec['booking'], $phone, $journey)->reference,
        'verify' => $engine->verifyCode($spec['booking'], $phone, $journey, 'invalid'),
        // The real extension service, T1 and T2 (B7): "extended", or the refusal code.
        'extend' => (function () use ($app, $spec, $actor) {
            try {
                $app->make(RtcExtension::class)->extend($spec['booking'], $actor(), $spec['minutes'], $spec['request_id'] ?? (string) Str::uuid());

                return 'extended';
            } catch (RtcRefused $refused) {
                return $refused->reason;
            }
        })(),
        'close' => $admin()->close($actor(), $spec['booking'], true)->id,
        'rtc-join' => $app->make(RtcJoin::class)->join($spec['booking'], $actor(), 'race-session', null, hash('sha256', 'race-nonce'))['role'],
        'rtc-switch' => $admin()->switchToLink($actor(), $spec['booking'], 'Race test reason for the switch', true),
        'rtc-enforce' => $app->make(RtcEnforcer::class)->run(),
        'rtc-webhook' => $app->make(RtcWebhook::class)->receive($spec['authorization'], $spec['body'])['outcome'],
        'rtc-exchange' => $app->make(RtcAdmissionExchange::class)->exchange($spec['join_id'], $spec['code'], $spec['proof'])['max_age'] > 0,
        'rtc-activate' => $app->make(RtcActivation::class)->activate($spec['join_id'], $actor(), $spec['session'], $spec['sid'])['permissions']['subscribe'],
        // RTC-G2-OBS-03: take the rollback's named lock and keep this connection open until killed.
        'rollback-lock-hold' => (function () use ($spec) {
            RtcRollbackGuard::assertRollbackAllowed();
            file_put_contents($spec['ready'].'-held', 'held');
            if ($spec['fail'] ?? false) {
                throw new RuntimeException('Simulated failure while the rollback lock is held.');
            }
            sleep(60);

            return 'held';
        })(),
        'meeting-channel' => $app->make(RtcChannelSetting::class)->change($actor(), MeetingChannel::from($spec['to']), MeetingChannel::from($spec['expected']), 'Race test reason')['default_channel'],
        // A rollback that meets a real database failure part-way (RTC-G2-OBS-03): a short wait for
        // metadata locks on this connection only, so a drop blocked by another session fails.
        'rtc-rollback-interrupted' => (function () {
            DB::statement('SET SESSION lock_wait_timeout = 5');
            try {
                Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true]);

                return 'rolled_back';
            } catch (Throwable $failure) {
                return 'failed:'.(str_contains($failure->getMessage(), 'Lock wait timeout') ? 'lock_wait_timeout' : $failure::class);
            }
        })(),
        'rtc-rollback' => (function () {
            try {
                Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true]);

                return 'rolled_back';
            } catch (RuntimeException $refused) {
                return str_contains($refused->getMessage(), 'Rollback refused') ? 'rollback_refused' : throw $refused;
            }
        })(),
    };
    echo json_encode(['result' => 'ok', 'value' => $result,
        'notices' => count(Notification::sentNotifications()[AnonymousNotifiable::class][''][BookingConfirmationNotification::class] ?? [])]);
} catch (BookingRefused $e) {
    echo json_encode(['result' => 'refused', 'reason' => $e->reason]);
} catch (SessionResultRefused $e) {
    echo json_encode(['result' => 'refused', 'reason' => $e->reason]);
} catch (RtcRefused $e) {
    echo json_encode(['result' => 'refused', 'reason' => $e->reason]);
} catch (RtcSettingRefused $e) {
    echo json_encode(['result' => 'refused', 'reason' => $e->reason]);
} catch (AvailabilityRefused $e) {
    echo json_encode(['result' => 'refused', 'reason' => 'availability', 'affected' => count($e->affected)]);
} catch (Throwable $e) {
    echo json_encode(['result' => 'error', 'class' => $e::class, 'message' => $e->getMessage()]);
}
