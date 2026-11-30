<?php

namespace App\Services\Concurrency;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Run an operation with a short InnoDB lock wait for this session, then put the
 * session's previous value back, whether the operation succeeded or failed
 * (T02-01a; shared since docs/03-design/ANIS-BOOKING-ENGINE-001.md 5.1). The
 * server's global setting is never changed. MySQL and MariaDB only; elsewhere the
 * operation runs as it is.
 *
 * The operation's own exception always wins: if putting the value back fails
 * too, that failure is logged and the original exception is rethrown. The wait
 * applies to each statement, and the transaction may be retried, so this is not
 * a bound on the whole operation.
 */
class LockWait
{
    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @param  string  $scope  Prefix of the log message, naming the caller (for example "Catalog").
     * @return T
     */
    public function run(Closure $operation, int $seconds, string $scope): mixed
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $operation();
        }

        $seconds = max(1, $seconds);
        $previous = (int) $connection->selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS seconds')->seconds;
        $connection->statement('SET SESSION innodb_lock_wait_timeout = '.$seconds);

        try {
            $result = $operation();
        } catch (Throwable $failure) {
            $this->restore($previous, $scope);

            throw $failure;
        }

        $this->restore($previous, $scope);

        return $result;
    }

    /**
     * Put the session's lock wait back. Never throws, so the operation's own result
     * or exception stands. If it cannot be put back, the connection is closed when no
     * transaction is open: the next query reconnects with the server's default lock
     * wait (and the configured session settings), so no later work in this process
     * runs with the shortened value. Inside an open transaction the connection is
     * kept (closing it would roll that transaction back); this is logged.
     */
    private function restore(int $seconds, string $scope): void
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

            Log::warning($scope.': the session lock wait could not be restored.', [
                'exception' => $failure::class,
                'driver_code' => $failure instanceof QueryException ? ($failure->errorInfo[1] ?? null) : null,
                'connection_closed' => $closed,
            ]);
        }
    }
}
