<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\BookingCodeNotification;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\LoginCodeNotification;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\ProvisionalAvailabilityImpact;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use App\Services\Booking\DemoCodeFile;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The local fallback demonstration without Meta. Each test starts with every condition
 * met, on a temporary demo database and code file; the real ones are never opened.
 */
class DemoCodeFileTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const DEMO = 'anis_demo_code_test';

    private const JOURNEY = 'a-secure-random-session-token-with-32-bytes';

    private const PHONE = '966551234567';

    private const SECOND_PHONE = '966551234568';

    private string $directory;

    private string $file;

    private string $suiteConnection;

    private Service $service;

    private BookingService $engine;

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        $this->suiteConnection = DB::getDefaultConnection();
        $this->directory = sys_get_temp_dir().'/anis-demo-code-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->file = $this->directory.'/code.txt';
        touch($database = $this->directory.'/anis-demo.sqlite');
        config(['database.connections.'.self::DEMO => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Artisan::call('migrate', ['--database' => self::DEMO, '--force' => true]);
        $this->connect(self::DEMO);

        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($provider);
        app(AvailabilityService::class)->createRule(User::factory()->admin()->create(), $provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);

        $this->app->detectEnvironment(fn () => 'local');
        config(['services.whatsapp.driver' => 'log', 'anis_booking.mode' => 'demo',
            'anis_booking.demo_phones' => [self::PHONE, self::SECOND_PHONE], 'anis_booking.demo_code_file' => true]);
        // Only this isolated test replaces E1's deliberately closed impact binding.
        $this->app->instance(AvailabilityImpact::class, new class implements AvailabilityImpact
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
        $this->useFile($this->file);
        app(DemoCodeFile::class)->watch();
        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            $this->logged[] = $event->message.json_encode($event->context);
        });
    }

    protected function tearDown(): void
    {
        $this->connect($this->suiteConnection);
        DB::purge(self::DEMO);
        // Release every PDO handle before deleting the files (required on Windows).
        unset($this->engine);
        gc_collect_cycles();
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            is_dir($file) ? rmdir($file) : unlink($file);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    private function connect(string $name): void
    {
        config(['database.default' => $name]);
        DB::setDefaultConnection($name);
    }

    private function useFile(string $file): void
    {
        $this->app->instance(DemoCodeFile::class, new DemoCodeFile($this->app, $file, $this->directory.'/anis-demo.sqlite'));
        Notification::forgetDrivers();
        $this->engine = app(BookingService::class);
    }

    private function hold(string $time = '07:00', string $phone = self::PHONE, string $journey = self::JOURNEY): Booking
    {
        return $this->engine->hold($this->service->id, CarbonImmutable::parse('2026-12-06 '.$time, 'UTC'), [
            'name' => 'اسم تجريبي', 'email' => 'person@example.test', 'phone' => $phone,
            'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => 40, 'gender' => 'female',
        ], $journey);
    }

    private function send(Booking $hold, string $journey = self::JOURNEY): void
    {
        $this->engine->sendCode($hold->id, $hold->phone, $journey);
    }

    private function code(): string
    {
        return is_file($this->file) ? (string) file_get_contents($this->file) : '';
    }

    private function assertCodeNeverLogged(string $code): void
    {
        $this->assertNotSame('', $code);
        $this->assertStringNotContainsString($code, implode("\n", $this->logged));
        $this->assertStringNotContainsString(self::PHONE, implode("\n", $this->logged));
    }

    private function issue(): string
    {
        $this->send($this->hold());
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/D', $this->code());

        return $this->code();
    }

    private function sendFails(Booking $hold, string $journey = self::JOURNEY): void
    {
        try {
            $this->send($hold, $journey);
        } catch (BookingRefused $refusal) {
            $this->assertSame('send', $refusal->reason);

            return;
        }
        $this->fail('Expected the send to fail.');
    }

    public function test_website_journey_completes_with_the_code_of_the_file_only(): void
    {
        $this->withSession(['_token' => 'csrf'])->withHeader('X-CSRF-TOKEN', 'csrf');
        $answer = $this->postJson(route('booking.start'), ['service_id' => $this->service->id, 'starts_at' => '2026-12-06T07:00:00+00:00',
            'name' => 'اسم تجريبي', 'email' => 'person@example.test', 'phone' => '0551234567',
            'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => '40', 'gender' => 'female'])->assertOk();
        $code = $this->code();
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/D', $code);
        $answer->assertDontSee($code);
        $this->postJson(route('booking.confirm'), ['code' => $code === '000000' ? '111111' : '000000'])->assertUnprocessable()->assertDontSee($code);
        $this->assertSame($code, $this->code());
        $this->postJson(route('booking.confirm'), ['code' => $code])->assertOk()->assertDontSee($code);
        $this->assertSame('confirmed', Booking::query()->sole()->status);
        $this->assertSame('', $this->code());
        $this->assertCodeNeverLogged($code);
        Http::assertNothingSent();
    }

    /** @return array<string, array{0: string}> */
    public static function missingConditions(): array
    {
        return array_map(fn ($case) => [$case], [
            'environment testing' => 'testing', 'environment production' => 'production', 'environment staging' => 'staging',
            'flag off' => 'flag', 'mode live' => 'live', 'mode off' => 'off', 'number not listed' => 'phone',
            'project database' => 'database',
        ]);
    }

    #[DataProvider('missingConditions')]
    public function test_nothing_is_written_when_one_condition_is_missing(string $case): void
    {
        $hold = $this->hold();
        match ($case) {
            'testing', 'production', 'staging' => $this->app->detectEnvironment(fn () => $case),
            'flag' => config(['anis_booking.demo_code_file' => false]),
            'live', 'off' => config(['anis_booking.mode' => $case]),
            'phone' => config(['anis_booking.demo_phones' => [self::SECOND_PHONE]]),
            'database' => $this->connect($this->suiteConnection),
        };
        $this->assertFalse(app(DemoCodeFile::class)->accepts(self::PHONE));
        app(WhatsAppChannel::class)->send(Notification::route('whatsapp', self::PHONE), new BookingCodeNotification('246813', $hold->id, 'any'));
        $this->assertSame('', $this->code());
        // The current behaviour of the log driver, unchanged.
        $this->assertStringContainsString('WhatsApp booking code (log driver, not sent)', implode("\n", $this->logged));
        $this->assertCodeNeverLogged('246813');
        $this->connect(self::DEMO);
    }

    public function test_meta_driver_never_writes_the_file(): void
    {
        config(['services.whatsapp.driver' => 'meta', 'services.whatsapp.phone_number_id' => '1122334455', 'services.whatsapp.access_token' => 'secret',
            'services.whatsapp.api_version' => 'v23.0', 'services.whatsapp.login_template' => 'login_code']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.one']]])]);
        $this->send($this->hold());
        $this->assertSame('', $this->code());
        Http::assertSent(fn (Request $request) => true);
    }

    public function test_login_codes_are_unchanged_and_never_reach_the_file(): void
    {
        app(WhatsAppChannel::class)->send(Notification::route('whatsapp', self::PHONE), new LoginCodeNotification('135790'));
        $this->assertSame('', $this->code());
        $this->assertStringContainsString('135790', implode("\n", $this->logged));
    }

    public function test_flag_is_off_by_default_and_the_real_file_is_not_served_or_tracked(): void
    {
        $this->assertFalse((require config_path('anis_booking.php'))['demo_code_file']);
        $file = str_replace('\\', '/', storage_path('app/demo-booking-code.txt'));
        foreach (array_filter(config('filesystems.disks'), fn ($disk) => $disk['driver'] === 'local') as $disk) {
            $this->assertStringStartsNotWith(str_replace('\\', '/', $disk['root']).'/', $file);
        }
        $this->assertStringStartsNotWith(str_replace('\\', '/', public_path()), $file);
        $this->assertStringStartsWith('*', (string) file_get_contents(storage_path('app/.gitignore')));
    }

    public function test_closed_gate_issues_no_code(): void
    {
        $this->app->bind(AvailabilityImpact::class, ProvisionalAvailabilityImpact::class);
        $this->engine = app(BookingService::class);
        $this->expectException(BookingRefused::class);
        try {
            $this->hold();
        } finally {
            $this->assertSame('', $this->code());
            $this->assertSame(0, Booking::query()->count());
        }
    }

    public function test_file_holds_only_the_latest_code(): void
    {
        $hold = $this->hold();
        $this->send($hold);
        $this->travel(61)->seconds();
        app(DemoCodeFile::class)->watch();
        $this->send($hold);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/D', $this->code());
        $this->assertTrue($this->engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, $this->code()));
        // Verified is not consumed yet.
        $this->assertNotSame('', $this->code());
    }

    /** @return array<string, array{0: string}> */
    public static function endings(): array
    {
        return array_map(fn ($case) => [$case], ['locked out' => 'locked', 'slot changed' => 'swapped', 'phone corrected' => 'moved', 'expired, next request' => 'expired-request',
            'expired, scheduler' => 'expired-scheduler', 'invalidated elsewhere, scheduler' => 'invalidated', 'mode switched, then expired' => 'mode']);
    }

    #[DataProvider('endings')]
    public function test_code_is_removed_once_it_cannot_be_used(string $case): void
    {
        $code = $this->issue();
        $hold = Booking::query()->sole();
        switch ($case) {
            case 'locked':
                foreach (range(1, 5) as $ignored) {
                    $this->assertSame($code, $this->code());
                    $this->engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, 'wrong');
                }
                break;
            case 'swapped':
                $this->hold('09:00');
                break;
            case 'moved':
                $this->engine->hold($this->service->id, CarbonImmutable::parse('2026-12-06 07:00', 'UTC'),
                    ['phone' => self::SECOND_PHONE] + $hold->only(['name', 'email', 'city', 'hospital', 'age', 'gender']), self::JOURNEY, $hold->id);
                break;
            case 'expired-request':
                $this->travel(5)->minutes();
                $this->engine->availableSlots($this->service->id, '2026-12-06', '2026-12-06');
                break;
            case 'expired-scheduler':
                $this->travel(299)->seconds();
                app(DemoCodeFile::class)->watch();
                $this->assertSame($code, $this->code());
                $this->travel(1)->seconds();
                app(DemoCodeFile::class)->watch();
                break;
            case 'invalidated':
                $hold->forceFill(['otp_invalidated_at' => now()])->save();
                app(DemoCodeFile::class)->watch();
                break;
            case 'mode':
                config(['anis_booking.mode' => 'live', 'anis_booking.demo_code_file' => false]);
                $this->travel(5)->minutes();
                $this->engine->availableSlots($this->service->id, '2026-12-06', '2026-12-06');
                break;
        }
        $this->assertSame('', $this->code());
        $this->assertCodeNeverLogged($code);
    }

    public function test_ending_an_older_code_keeps_a_newer_one(): void
    {
        $this->issue();
        $first = Booking::query()->sole();
        $this->send($this->hold('09:00', self::SECOND_PHONE, 'another-secure-random-session-token-32b'), 'another-secure-random-session-token-32b');
        $newer = $this->code();
        foreach (range(1, 5) as $ignored) {
            $this->engine->verifyCode($first->id, self::PHONE, self::JOURNEY, 'wrong');
        }
        $this->assertNotNull($first->fresh()->otp_invalidated_at);
        $this->assertSame($newer, $this->code());
    }

    public function test_late_delivery_of_a_replaced_code_does_not_overwrite_the_newer_one(): void
    {
        $newer = $this->issue();
        $hold = Booking::query()->sole();
        try {
            app(WhatsAppChannel::class)->send(Notification::route('whatsapp', self::PHONE), new BookingCodeNotification('246813', $hold->id, 'replaced-generation'));
            $this->fail('Expected the late delivery to be refused.');
        } catch (\RuntimeException $failure) {
            $this->assertStringNotContainsString('246813', $failure->getMessage().$failure->getTraceAsString());
        }
        $this->assertSame($newer, $this->code());
    }

    public function test_failed_write_is_a_failed_send(): void
    {
        mkdir($this->directory.'/folder');
        $this->useFile($this->directory.'/folder');
        $hold = $this->hold();
        $this->sendFails($hold);
        $this->assertNotNull($hold->fresh()->otp_invalidated_at);
        $this->assertNull($hold->fresh()->otp_sent_at);
        $this->assertSame('held', $hold->fresh()->status);
        $this->assertSame([], array_filter($this->logged, fn ($line) => str_contains($line, 'log driver')));
    }

    public function test_nothing_is_written_without_a_running_scheduler(): void
    {
        $this->travel(21)->seconds();
        $hold = $this->hold();
        $this->sendFails($hold);
        $this->assertSame('', $this->code());
        $this->assertNotNull($hold->fresh()->otp_invalidated_at);
    }

    public function test_watch_task_is_scheduled_for_the_local_demonstration_only(): void
    {
        $tasks = function (): int {
            $this->app->instance(Schedule::class, $schedule = new Schedule);
            \Illuminate\Support\Facades\Schedule::clearResolvedInstances();
            require base_path('routes/console.php');

            return count(array_filter($schedule->events(), fn ($event) => $event->isRepeatable()));
        };
        $this->assertSame(1, $tasks());
        config(['anis_booking.demo_code_file' => false]);
        $this->assertSame(0, $tasks());
        config(['anis_booking.demo_code_file' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame(0, $tasks());
    }
}
