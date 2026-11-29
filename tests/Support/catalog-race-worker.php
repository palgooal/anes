<?php

/*
 * One catalog operation in its own PHP process, with its own database connection,
 * for CatalogConcurrencyTest (docs/03-design/ANIS-SERVICES-002.md 4 and 9). It is
 * started by that test only, inherits the test's environment, and refuses to run
 * unless TestDatabaseGuard accepts the database as an isolated MariaDB test database.
 *
 * Argument: a JSON object {op, actor, args, start_file?, lock_wait_timeout?}.
 * Output (last line): {"result": "ok", "id": ...} | {"result": "refused", "errors": {...}}
 *                     | {"result": "error", "class": ..., "message": ...}
 */

use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Catalog\CatalogOperationRefused;
use App\Services\Catalog\ProviderManager;
use App\Services\Catalog\ServiceManager;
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

    if (isset($spec['lock_wait_timeout'])) {
        // The catalog sets its own session lock wait (T02-01a): use its setting.
        config(['services_catalog.lock_wait_seconds' => (int) $spec['lock_wait_timeout']]);
    }

    // Connect first, then wait for the start signal, so every worker starts together.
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

    $services = $app->make(ServiceManager::class);
    $providers = $app->make(ProviderManager::class);
    $actor = User::query()->findOrFail($spec['actor']);
    $args = $spec['args'] ?? [];
    $service = fn () => (new Service)->forceFill(['id' => $args['service']])->setAttribute('exists', true);
    $profile = fn () => (new ServiceProvider)->forceFill(['id' => $args['profile']])->setAttribute('exists', true);

    $id = match ($spec['op']) {
        'create' => $services->create($actor, $args['data'])->id,
        'update' => $services->update($actor, $service(), $args['data'])->id,
        'activate' => $services->activate($actor, $service())->id,
        'deactivate' => $services->deactivate($actor, $service(), $args['reason'])->id,
        'move' => $services->move($actor, $service(), $args['direction'])->id,
        'create-profile' => $providers->createProfile($actor, User::query()->findOrFail($args['account']), $args['specialization'])->id,
        'specialization' => $providers->updateSpecialization($actor, $profile(), $args['specialization'])->id,
        'grant' => $providers->grant($actor, $service(), $profile())->id,
        'revoke' => $providers->revoke($actor, $service(), $profile(), $args['reason']) ?? null,
    };

    $report(['result' => 'ok', 'id' => $id]);
} catch (CatalogOperationRefused $refused) {
    $report(['result' => 'refused', 'errors' => $refused->errors]);
} catch (Throwable $error) {
    $report(['result' => 'error', 'class' => $error::class, 'message' => mb_substr($error->getMessage(), 0, 300)]);
}
