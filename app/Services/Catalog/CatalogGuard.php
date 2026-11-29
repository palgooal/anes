<?php

namespace App\Services\Catalog;

use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Locks shared by the catalog operations, always taken in the approved order
 * (docs/03-design/ANIS-SERVICES-002.md 4.1): the catalog lock row first, then
 * users, then services. Must run inside the operation's transaction.
 */
class CatalogGuard
{
    /**
     * Serialise creating and reordering services, even on an empty table.
     */
    public function lockCatalog(): void
    {
        $row = DB::table('catalog_locks')->where('name', 'services')->lockForUpdate()->first();

        if ($row === null) {
            throw new CatalogLockUnavailable('The catalog lock row "services" is missing.');
        }
    }

    /**
     * Re-read the acting account under lock and check it may still manage
     * services (REV-TD-02). The instance loaded for the request is not trusted.
     */
    public function lockActor(User $actor): User
    {
        $fresh = User::query()->whereKey($actor->getKey())->lockForUpdate()->first();

        if ($fresh === null || Gate::forUser($fresh)->denies('manage-services')) {
            throw CatalogOperationRefused::notAuthorized();
        }

        return $fresh;
    }

    /**
     * Lock the acting account and another account together, in ascending id
     * (the approved lock order), and check the actor. The other account is
     * returned as read under lock, or null when it no longer exists.
     *
     * @return array{0: User, 1: User|null}
     */
    public function lockActorAndAccount(User $actor, int $accountId): array
    {
        $rows = User::query()
            ->whereKey(array_unique([$actor->getKey(), $accountId]))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $fresh = $rows->get($actor->getKey());

        if ($fresh === null || Gate::forUser($fresh)->denies('manage-services')) {
            throw CatalogOperationRefused::notAuthorized();
        }

        return [$fresh, $rows->get($accountId)];
    }

    /**
     * Run a catalog operation with a short InnoDB lock wait for this session
     * (T02-01a: services_catalog.lock_wait_seconds, 5 s by default), so a blocked
     * operation gives up well before a web request would, then put the session's
     * previous value back, whether the operation succeeded or failed. The server's
     * global setting is never changed. MySQL and MariaDB only; elsewhere the
     * operation runs as it is.
     *
     * The operation's own exception always wins: if putting the value back fails
     * too, that failure is logged and the original exception is rethrown. The wait
     * applies to each statement, and the transaction may be retried, so this is not
     * a bound on the whole operation.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function withLockWait(Closure $operation): mixed
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $operation();
        }

        $seconds = max(1, (int) config('services_catalog.lock_wait_seconds', 5));
        $previous = (int) $connection->selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS seconds')->seconds;
        $connection->statement('SET SESSION innodb_lock_wait_timeout = '.$seconds);

        try {
            $result = $operation();
        } catch (Throwable $failure) {
            $this->restoreLockWait($previous);

            throw $failure;
        }

        $this->restoreLockWait($previous);

        return $result;
    }

    /**
     * Put the session's lock wait back. Never throws, so the operation's own result
     * or exception stands. If it cannot be put back, the connection is closed when no
     * transaction is open: the next query reconnects with the server's default lock
     * wait (and the configured session settings), so no later work in this process
     * runs with the catalog's value. Inside an open transaction the connection is
     * kept (closing it would roll that transaction back); this is logged.
     */
    private function restoreLockWait(int $seconds): void
    {
        $connection = DB::connection();

        try {
            $connection->statement('SET SESSION innodb_lock_wait_timeout = '.$seconds);

            return;
        } catch (Throwable $failure) {
            $closed = $connection->transactionLevel() === 0;

            if ($closed) {
                $connection->disconnect();
            }

            Log::warning('Catalog: the session lock wait could not be restored.', [
                'exception' => $failure::class,
                'driver_code' => $failure instanceof QueryException ? ($failure->errorInfo[1] ?? null) : null,
                'connection_closed' => $closed,
            ]);
        }
    }
}
