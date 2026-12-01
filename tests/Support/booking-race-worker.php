<?php

use App\Notifications\BookingConfirmationNotification;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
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
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
    $spec = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
    config(['anis_booking.mode' => $spec['mode'], 'anis_booking.demo_phones' => $spec['mode'] === 'demo' ? ['966551234567', '966551234568'] : []]);
    $app->instance(AvailabilityImpact::class, new class implements AvailabilityImpact
    {
        public function isProvisional(): bool
        {
            return false;
        }

        public function affectedBookings(?int $providerId): array
        {
            return [];
        }
    });
    DB::connection()->getPdo();
    file_put_contents($spec['ready'], 'ready');
    $deadline = microtime(true) + 30;
    while (! file_exists($spec['start'])) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('No race start signal.');
        }
        usleep(10000);
    }
    $engine = $app->make(BookingService::class);
    $phone = $spec['phone'] ?? '966551234567';
    $journey = $spec['journey'] ?? str_repeat('a', 40);
    $result = match ($spec['op']) {
        'hold' => $engine->hold($spec['service'], CarbonImmutable::parse('2026-12-06 '.($spec['time'] ?? '07:00'), 'UTC'), [
            'phone' => $phone, 'name' => 'Race test', 'email' => 'race@example.test', 'city' => 'Test city',
            'hospital' => 'Test hospital', 'age' => 30, 'gender' => 'male',
        ], $journey)->id,
        'send' => $engine->sendCode($spec['booking'], $phone, $journey),
        'confirm' => $engine->confirm($spec['booking'], $phone, $journey)->reference,
        'verify' => $engine->verifyCode($spec['booking'], $phone, $journey, 'invalid'),
    };
    echo json_encode(['result' => 'ok', 'value' => $result,
        'notices' => count(Notification::sentNotifications()[AnonymousNotifiable::class][''][BookingConfirmationNotification::class] ?? [])]);
} catch (BookingRefused $e) {
    echo json_encode(['result' => 'refused', 'reason' => $e->reason]);
} catch (Throwable $e) {
    echo json_encode(['result' => 'error', 'class' => $e::class, 'message' => $e->getMessage()]);
}
