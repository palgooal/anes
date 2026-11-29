<?php

/*
 * T02-01a - one-off correction of TIMESTAMP values written before the database
 * session time zone was set to UTC. Run by hand only; it is not a migration.
 *
 *   cd /home/latefcare/anis
 *   php deploy/t02-01a-utc-correction.php            check only (default): nothing is written
 *   php deploy/t02-01a-utc-correction.php --apply    correct, in one transaction
 *
 * Why: the application writes UTC, but the production sessions used the server zone
 * (SYSTEM = EET, +02:00 for every value present). A value written as "10:00" was
 * stored as the instant 08:00 UTC. Once sessions are UTC (config/database.php),
 * those values must move by +2 hours to keep meaning what the application wrote.
 *
 * Scope: only the application-written TIMESTAMP columns of four tables, as found by
 * the read-only production inventory of 2026-11-30 (users, one_time_codes,
 * whatsapp_settings, whatsapp_settings_audits). Database-filled columns
 * (failed_jobs.failed_at) and empty tables are left alone. NULL stays NULL; the
 * fractional seconds are kept; no other column changes.
 *
 * Safety:
 * - Runs only in production on the database latefcare_anis, or on an isolated
 *   anes_tmp_* test database. Every column must exist as a TIMESTAMP without an
 *   automatic ON UPDATE.
 * - --apply works in one REPEATABLE READ transaction: it first locks every row of the
 *   four tables (a locking read of each whole table also blocks inserts), then
 *   checks the inventory again under those locks, then corrects. A concurrent write
 *   either waits until the commit or makes the run stop (lock wait 10 s), and
 *   nothing is changed.
 * - Refuses unless the data matches the inventory exactly (row counts, and per
 *   column the count, minimum and maximum). After the correction the same data
 *   reads as "already applied", so it cannot be applied twice.
 * - Inside the transaction, every corrected row is compared value by value, and
 *   every other column through a hash; any difference rolls everything back.
 * - Prints dates and counts only: no names, phones, emails, codes or secrets.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

const T02_OFFSET_HOURS = 2;

const T02_PRODUCTION_DATABASE = 'latefcare_anis';

/** The application-written TIMESTAMP columns in scope. */
const T02_COLUMNS = [
    'one_time_codes' => ['expires_at', 'consumed_at', 'invalidated_at', 'created_at', 'updated_at'],
    'users' => ['email_verified_at', 'created_at', 'updated_at'],
    'whatsapp_settings' => [
        'database_source_activated_at', 'created_at', 'updated_at',
        'test_token_expires_at', 'test_token_checked_at', 'test_token_status_started_at', 'test_token_check_failed_at',
        'production_token_expires_at', 'production_token_checked_at', 'production_token_status_started_at', 'production_token_check_failed_at',
    ],
    'whatsapp_settings_audits' => ['created_at'],
];

/**
 * The production inventory of 2026-11-30, as read in a +02:00 session (what the
 * application has been seeing). Rows per table; per column [count, min, max].
 */
const T02_EXPECTED = [
    'one_time_codes' => ['rows' => 2, 'columns' => [
        'expires_at' => [2, '2026-11-24 20:04:03', '2026-11-25 21:17:12'],
        'consumed_at' => [2, '2026-11-24 20:00:11', '2026-11-25 21:12:24'],
        'invalidated_at' => [0, null, null],
        'created_at' => [2, '2026-11-24 19:59:04', '2026-11-25 21:12:12'],
        'updated_at' => [2, '2026-11-24 20:00:11', '2026-11-25 21:12:24'],
    ]],
    'users' => ['rows' => 2, 'columns' => [
        'email_verified_at' => [0, null, null],
        'created_at' => [2, '2026-11-22 15:10:56', '2026-11-24 19:55:27'],
        'updated_at' => [2, '2026-11-22 18:11:04', '2026-11-24 19:58:47'],
    ]],
    'whatsapp_settings' => ['rows' => 1, 'columns' => [
        'database_source_activated_at' => [0, null, null],
        'created_at' => [1, '2026-11-22 19:06:50', '2026-11-22 19:06:50'],
        'updated_at' => [1, '2026-11-22 23:38:54', '2026-11-22 23:38:54'],
        'test_token_expires_at' => [1, '2026-11-23 01:00:00', '2026-11-23 01:00:00'],
        'test_token_checked_at' => [1, '2026-11-22 23:38:53', '2026-11-22 23:38:53'],
        'test_token_status_started_at' => [1, '2026-11-22 23:38:53.883246', '2026-11-22 23:38:53.883246'],
        'test_token_check_failed_at' => [0, null, null],
        'production_token_expires_at' => [0, null, null],
        'production_token_checked_at' => [0, null, null],
        'production_token_status_started_at' => [0, null, null],
        'production_token_check_failed_at' => [0, null, null],
    ]],
    'whatsapp_settings_audits' => ['rows' => 7, 'columns' => [
        'created_at' => [7, '2026-11-22 19:06:50', '2026-11-22 23:39:22'],
    ]],
];

$apply = in_array('--apply', array_slice($argv, 1), true);
$unknown = array_diff(array_slice($argv, 1), ['--apply']);
$say = fn (string $text) => print '[t02-01a] '.$text.PHP_EOL;
$stop = function (string $text, int $code = 1) use ($say): never {
    $say(($code === 0 ? '' : 'REFUSED: ').$text);
    exit($code);
};

if ($unknown !== []) {
    $stop('unknown option. Use --apply, or no option for a check only.', 2);
}

$connection = DB::connection();
$database = (string) $connection->getDatabaseName();
$environment = (string) $app->environment();

if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
    $stop('a MySQL or MariaDB connection is required. Nothing was changed.');
}

if (! ($environment === 'production' || ($environment === 'testing' && preg_match('/^anes_tmp_[a-z0-9_]+$/', $database)))) {
    $stop("this script runs in production only (environment: {$environment}). Nothing was changed.");
}

if ($environment === 'production' && $database !== T02_PRODUCTION_DATABASE) {
    $stop('the production database must be '.T02_PRODUCTION_DATABASE." (connected to: {$database}). Nothing was changed.");
}

$pdo = $connection->getPdo();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$pdo->exec('SET SESSION innodb_lock_wait_timeout = 10');

$schema = $pdo->prepare('SELECT DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');

foreach (T02_COLUMNS as $table => $columns) {
    foreach ($columns as $column) {
        $schema->execute([$database, $table, $column]);
        $definition = $schema->fetch(PDO::FETCH_ASSOC);

        if ($definition === false || strtolower($definition['DATA_TYPE']) !== 'timestamp' || str_contains(strtolower((string) $definition['EXTRA']), 'on update')) {
            $say("REFUSED: {$table}.{$column} is not a plain TIMESTAMP column. Nothing was changed.");
            exit(1);
        }
    }
}
$zone = fn (string $zone) => $pdo->exec("SET SESSION time_zone = '{$zone}'");
$quote = fn (string $name) => '`'.str_replace('`', '``', $name).'`';

/** Row counts and per-column count/min/max, in the current session zone. */
$fingerprint = function () use ($pdo, $quote): array {
    $result = [];

    foreach (T02_COLUMNS as $table => $columns) {
        $result[$table]['rows'] = (int) $pdo->query('SELECT COUNT(*) FROM '.$quote($table))->fetchColumn();

        foreach ($columns as $column) {
            $row = $pdo->query(sprintf('SELECT COUNT(%1$s), MIN(%1$s), MAX(%1$s) FROM %2$s', $quote($column), $quote($table)))->fetch(PDO::FETCH_NUM);
            $result[$table]['columns'][$column] = [(int) $row[0], $row[1], $row[2]];
        }
    }

    return $result;
};

$print = function (string $title, array $print) use ($say): void {
    $say($title);

    foreach ($print as $table => $data) {
        $say(sprintf('  %s: %d rows', $table, $data['rows']));

        foreach ($data['columns'] as $column => [$count, $min, $max]) {
            if ($count > 0) {
                $say(sprintf('    %-36s %d  %s .. %s', $column, $count, $min, $max));
            }
        }
    }
};

/** Every value in scope plus a hash of every other column, per row, in the current zone. */
$rows = function (bool $lock) use ($pdo, $quote, $database): array {
    $result = [];

    foreach (T02_COLUMNS as $table => $columns) {
        $all = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
        $all->execute([$database, $table]);
        $others = array_values(array_diff($all->fetchAll(PDO::FETCH_COLUMN), $columns, ['id']));
        $select = implode(', ', array_map($quote, array_merge(['id'], $columns, $others)));

        foreach ($pdo->query("SELECT {$select} FROM {$quote($table)} ORDER BY `id`".($lock ? ' FOR UPDATE' : ''))->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[$table][$row['id']] = [
                'values' => array_intersect_key($row, array_flip($columns)),
                'others' => hash('sha256', serialize(array_intersect_key($row, array_flip($others)))),
            ];
        }
    }

    return $result;
};

// --- state -------------------------------------------------------------------------------

$zone('+02:00');
$asWritten = $fingerprint();
$zone('+00:00');
$asCorrected = $fingerprint();

if ($asCorrected == T02_EXPECTED) {
    $print('Already applied: in a UTC session the values are those the application wrote.', $asCorrected);
    $stop('nothing to do. Nothing was changed.', 0);
}

if ($asWritten != T02_EXPECTED) {
    $print('Found (as the application saw it, +02:00 session):', $asWritten);
    $stop('the data does not match the inventory of 2026-11-30. Take a new read-only inventory. Nothing was changed.');
}

foreach (T02_EXPECTED as $table => $data) {
    foreach ($data['columns'] as $column => [$count, $min]) {
        if ($count > 0 && $min < '2026-10-25 01:00:00') {
            $stop("{$table}.{$column} holds a summer-time value: a fixed +2 h is not exact. Nothing was changed.");
        }
    }
}

$print('Before (as the application saw it, +02:00 session):', $asWritten);

if (! $apply) {
    $say('Check only: the data matches the inventory and can be corrected by +'.T02_OFFSET_HOURS.' h.');
    $stop('run again with --apply to correct it. Nothing was changed.', 0);
}

// --- correction --------------------------------------------------------------------------

$pdo->beginTransaction();

try {
    // Lock every row first (and, with REPEATABLE READ, the gaps: no insert either),
    // then check the inventory again under those locks.
    $zone('+02:00');
    $before = $rows(lock: true);
    $lockedAsWritten = $fingerprint();
    $zone('+00:00');

    if ($fingerprint() == T02_EXPECTED) {
        $pdo->rollBack();
        $stop('already applied by another run. Nothing was changed.', 0);
    }

    if ($lockedAsWritten != T02_EXPECTED) {
        throw new RuntimeException('the data changed between the check and the locks.');
    }

    $zone('+00:00');
    foreach (T02_COLUMNS as $table => $columns) {
        $set = implode(', ', array_map(fn ($c) => sprintf('%1$s = %1$s + INTERVAL %2$d HOUR', $quote($c), T02_OFFSET_HOURS), $columns));
        $pdo->exec("UPDATE {$quote($table)} SET {$set}");
    }

    $after = $rows(lock: false);

    if ($after !== $before) {
        throw new RuntimeException('a corrected row does not read, in UTC, as it read before in +02:00, or another column changed.');
    }

    if ($fingerprint() != T02_EXPECTED) {
        throw new RuntimeException('the corrected data does not match the inventory in UTC.');
    }

    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $stop('the correction was rolled back: '.$error->getMessage().' Nothing was changed.');
}

$print('After (UTC session, what the application now reads):', $fingerprint());
$say('Corrected. Rows checked one by one; other columns unchanged.');
