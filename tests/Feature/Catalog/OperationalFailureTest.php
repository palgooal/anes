<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\OperationalFailure;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * REV-B6-02: what counts as an operational database failure, decided by driver
 * code only, and diagnostics that never carry SQL text or values.
 */
class OperationalFailureTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: int, 3: ?string}>
     */
    public static function codes(): array
    {
        return [
            'mysql lock wait' => ['mysql', 'HY000', 1205, 'lock_wait_timeout'],
            'mysql deadlock' => ['mysql', '40001', 1213, 'deadlock'],
            'mariadb deadlock' => ['mariadb', '40001', 1213, 'deadlock'],
            'mysql gone away' => ['mysql', 'HY000', 2006, 'connection_lost'],
            'mysql lost during query' => ['mysql', 'HY000', 2013, 'connection_lost'],
            'mysql link failure' => ['mysql', '08S01', 0, 'connection_lost'],
            'mysql serialization' => ['mysql', '40001', 0, 'serialization'],
            'mysql disk full' => ['mysql', 'HY000', 1021, 'storage_full'],
            'mysql table full' => ['mysql', 'HY000', 1114, 'storage_full'],
            'mysql storage engine' => ['mysql', 'HY000', 1030, 'storage_engine'],
            'mysql read only' => ['mysql', 'HY000', 1290, 'read_only'],
            'sqlite busy' => ['sqlite', 'HY000', 5, 'busy'],
            'sqlite locked' => ['sqlite', 'HY000', 6, 'locked'],
            'sqlite read only' => ['sqlite', 'HY000', 8, 'read_only'],
            'sqlite io error' => ['sqlite', 'HY000', 10, 'io_error'],
            'sqlite full' => ['sqlite', 'HY000', 13, 'storage_full'],
            // Not operational: data, integrity, syntax, programming, connection set-up.
            'mysql data too long' => ['mysql', '22001', 1406, null],
            'mysql duplicate' => ['mysql', '23000', 1062, null],
            'mysql foreign key' => ['mysql', '23000', 1452, null],
            'mysql no default' => ['mysql', 'HY000', 1364, null],
            'mysql unknown column' => ['mysql', '42S22', 1054, null],
            'mysql access denied' => ['mysql', 'HY000', 1045, null],
            'mysql cannot connect' => ['mysql', 'HY000', 2002, null],
            'mysql read only transaction' => ['mysql', '25006', 1792, null],
            'sqlite error' => ['sqlite', 'HY000', 1, null],
            'sqlite constraint' => ['sqlite', '23000', 19, null],
            'sqlite code on mysql' => ['mysql', 'HY000', 13, null],
            'mysql code on sqlite' => ['sqlite', 'HY000', 1205, null],
            'other driver' => ['pgsql', '40001', 1213, null],
        ];
    }

    #[DataProvider('codes')]
    public function test_the_kind_follows_the_driver_code(string $driver, string $state, int $code, ?string $kind): void
    {
        $this->assertSame($kind, OperationalFailure::kind($this->exception($state, $code, 'any message'), $driver));
    }

    public function test_the_message_is_never_used(): void
    {
        $text = 'Lock wait timeout exceeded; try restarting transaction; server has gone away; database is locked';

        $this->assertNull(OperationalFailure::kind($this->exception('22001', 1406, $text), 'mysql'));
        $this->assertNull(OperationalFailure::kind($this->exception('HY000', 1, $text), 'sqlite'));
    }

    public function test_the_context_names_the_statement_from_identifiers_only(): void
    {
        $cases = [
            "insert into `audit_logs` (`reason`) values ('سبب سري')" => 'insert audit_logs',
            'insert into "audit_logs" ("reason") values (?)' => 'insert audit_logs',
            "update `services` set `name` = 'اسم سري' where `id` = 1" => 'update services',
            'delete from `service_eligibilities` where `id` = ?' => 'delete service_eligibilities',
            "select * from `users` where `email` = 'a@b.test' for update" => 'select users',
            "SAVEPOINT trans2 'x'" => 'savepoint',
        ];

        foreach ($cases as $sql => $statement) {
            $context = OperationalFailure::context(new QueryException('mysql', $sql, ['سبب سري'], $this->pdo('HY000', 1205, 'Lock wait timeout exceeded')));

            $this->assertSame($statement, $context['statement']);
            $this->assertSame(['exception', 'sqlstate', 'driver_code', 'statement', 'thrown_at'], array_keys($context));

            foreach (['سبب سري', 'اسم سري', 'a@b.test', "'x'", 'values', 'where', 'Lock wait'] as $private) {
                $this->assertStringNotContainsString($private, json_encode($context, JSON_UNESCAPED_UNICODE));
            }
        }
    }

    public function test_an_open_transaction_is_reported_conservatively(): void
    {
        $this->assertFalse(OperationalFailure::transactionStillOpen(null));
        $this->assertFalse(OperationalFailure::transactionStillOpen(fn () => null));

        $pdo = new \PDO('sqlite::memory:');
        $this->assertFalse(OperationalFailure::transactionStillOpen($pdo));
        $pdo->beginTransaction();
        $this->assertTrue(OperationalFailure::transactionStillOpen($pdo));
    }

    private function exception(string $state, int $code, string $text): QueryException
    {
        return new QueryException('testing', 'insert into audit_logs values (?)', [], $this->pdo($state, $code, $text));
    }

    private function pdo(string $state, int $code, string $text): PDOException
    {
        return new class($state, $code, $text) extends PDOException
        {
            public function __construct(string $state, int $code, string $text)
            {
                parent::__construct("SQLSTATE[{$state}]: {$code} {$text}");
                $this->code = $state;
                $this->errorInfo = [$state, $code, $text];
            }
        };
    }
}
