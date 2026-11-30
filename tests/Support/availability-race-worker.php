<?php

/*
 * One availability operation in its own PHP process and database connection, for
 * AvailabilityConcurrencyTest. Started by that test only; refuses to run unless
 * TestDatabaseGuard accepts the database as an isolated MariaDB test database.
 *
 * Argument: JSON {op, actor, args, start_file?}.
 * Output (last line): {"result": "ok", "id": ...} | {"result": "refused", "errors": {...}}
 *                     | {"result": "error", "class": ..., "message": ...}
 */

use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityRefused;
use App\Services\Availability\AvailabilityService;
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

    $service = $app->make(AvailabilityService::class);
    $actor = User::query()->findOrFail($spec['actor']);
    $args = $spec['args'];
    $provider = isset($args['provider']) ? ServiceProvider::query()->findOrFail($args['provider']) : null;

    $id = match ($spec['op']) {
        'rule' => $service->createRule($actor, $provider, $args['data'])->id,
        'block' => $service->createBlock($actor, $provider, $args['data'])->id,
    };

    $report(['result' => 'ok', 'id' => $id]);
} catch (AvailabilityRefused $refused) {
    $report(['result' => 'refused', 'errors' => $refused->errors]);
} catch (Throwable $error) {
    $report(['result' => 'error', 'class' => $error::class, 'message' => mb_substr($error->getMessage(), 0, 300)]);
}
