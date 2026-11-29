<?php

namespace App\Services\Catalog;

use Illuminate\Database\QueryException;
use PDO;
use Throwable;

/**
 * Which database errors are operational failures (the database could not complete
 * a correct statement right now), as opposed to errors in the data or the code.
 * Only these are shown to the user as SVC-ERR-16; everything else stays a server
 * error (REV-B6-02).
 *
 * The decision uses the driver's error code only, never the message: a
 * QueryException message embeds the SQL with its bound values, so text matching
 * (as Laravel's ConcurrencyErrorDetector and LostConnectionDetector do, for their
 * own retry purposes) could be steered by a value the user typed. Codes reviewed
 * against Laravel 13.42 detectors; connection set-up errors (2002, 1045) are left
 * out because they happen before any operation starts.
 */
final class OperationalFailure
{
    /** MySQL and MariaDB driver codes. */
    private const MYSQL = [
        1205 => 'lock_wait_timeout',
        1213 => 'deadlock',
        2006 => 'connection_lost',
        2013 => 'connection_lost',
        1021 => 'storage_full',
        1114 => 'storage_full',
        1030 => 'storage_engine',
        1290 => 'read_only',
    ];

    /** SQLite primary result codes. */
    private const SQLITE = [
        5 => 'busy',
        6 => 'locked',
        8 => 'read_only',
        10 => 'io_error',
        13 => 'storage_full',
    ];

    /**
     * The kind of operational failure, or null when the error is not one.
     */
    public static function kind(QueryException $exception, string $driver): ?string
    {
        $state = (string) $exception->getCode();
        $code = is_numeric($exception->errorInfo[1] ?? null) ? (int) $exception->errorInfo[1] : null;

        return match ($driver) {
            'mysql', 'mariadb' => match (true) {
                $code !== null && isset(self::MYSQL[$code]) => self::MYSQL[$code],
                $state === '40001' => 'serialization',
                str_starts_with($state, '08') => 'connection_lost',
                default => null,
            },
            'sqlite' => $code !== null && isset(self::SQLITE[$code]) ? self::SQLITE[$code] : null,
            default => null,
        };
    }

    /**
     * Safe diagnostics: exception class, codes, the statement type and table taken
     * from SQL identifiers only, and where in the application it was thrown. Never
     * the SQL text, the bindings or the message.
     *
     * @return array<string, mixed>
     */
    public static function context(Throwable $exception): array
    {
        $context = ['exception' => $exception::class];

        if ($exception instanceof QueryException) {
            $context['sqlstate'] = (string) $exception->getCode();
            $context['driver_code'] = $exception->errorInfo[1] ?? null;
            $context['statement'] = self::statement($exception->getSql());
        }

        $context['thrown_at'] = self::location($exception);

        return $context;
    }

    /**
     * True when the connection still holds an open transaction, in which case the
     * outcome cannot be stated to the user.
     */
    public static function transactionStillOpen(mixed $pdo): bool
    {
        try {
            return $pdo instanceof PDO && $pdo->inTransaction();
        } catch (Throwable) {
            return true;
        }
    }

    private static function statement(string $sql): ?string
    {
        $patterns = [
            'insert' => '/^\s*insert\s+(?:ignore\s+)?into\s+[`"\[]?(\w+)/i',
            'update' => '/^\s*update\s+[`"\[]?(\w+)/i',
            'delete' => '/^\s*delete\s+from\s+[`"\[]?(\w+)/i',
            'select' => '/^\s*select\b.*?\bfrom\s+[`"\[]?(\w+)/is',
        ];

        foreach ($patterns as $verb => $pattern) {
            if (preg_match($pattern, $sql, $match)) {
                return $verb.' '.$match[1];
            }
        }

        // Any other statement: its first keyword only.
        return preg_match('/^\s*([A-Za-z]+)/', $sql, $match) ? strtolower($match[1]) : null;
    }

    private static function location(Throwable $exception): ?string
    {
        $app = app_path().DIRECTORY_SEPARATOR;

        foreach ($exception->getTrace() as $frame) {
            if (isset($frame['file']) && str_starts_with($frame['file'], $app)) {
                return 'app/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($frame['file'], strlen($app))).':'.($frame['line'] ?? 0);
            }
        }

        return null;
    }
}
