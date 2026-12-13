<?php

/*
 * One sign-in code operation in its own PHP process, with its own database connection,
 * for OtpLimiterConcurrencyTest (PND-AUTH-01: limits applied atomically). Started by
 * that test only; refuses to run unless TestDatabaseGuard accepts the database as an
 * isolated MariaDB test database.
 *
 * Argument: a JSON object {op, subject?, code?, start_file?}.
 * Output (last line): {"result": "ok", "value": ...} | {"result": "error", "class": ..., "message": ...}
 */

use App\Models\OneTimeCode;
use App\Services\Auth\OtpLimiter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabaseGuard;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$report = function (array $outcome): never {
    fwrite(STDOUT, PHP_EOL.json_encode($outcome, JSON_UNESCAPED_UNICODE).PHP_EOL);
    exit(0);
};

try {
    TestDatabaseGuard::assertSafe($app);

    if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
        throw new RuntimeException('The race worker runs on an isolated MariaDB test database only.');
    }

    $spec = json_decode($argv[1] ?? '', true, flags: JSON_THROW_ON_ERROR);

    // Only the daily limit is raced: no minute between two issues.
    config(['auth.one_time_codes.resend_after_seconds' => 0]);

    DB::connection()->getPdo();

    if (isset($spec['start_file'])) {
        $deadline = microtime(true) + 30;

        while (! file_exists($spec['start_file'])) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('No start signal.');
            }

            usleep(2000);
        }
    }

    $limiter = $app->make(OtpLimiter::class);

    $value = match ($spec['op']) {
        'reserve' => $limiter->reserve($spec['subject'])->allowed,
        'strike' => $limiter->strike($spec['subject']),
        'wrong' => OneTimeCode::query()->findOrFail($spec['code'])->registerFailure()['killed'],
    };

    $report(['result' => 'ok', 'value' => $value]);
} catch (Throwable $error) {
    $report(['result' => 'error', 'class' => $error::class, 'message' => mb_substr($error->getMessage(), 0, 300)]);
}
