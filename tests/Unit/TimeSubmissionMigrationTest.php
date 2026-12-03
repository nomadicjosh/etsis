<?php

declare(strict_types=1);

namespace Tests\Unit;

use ArrayObject;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema;
use Qubus\Expressive\Schema\AlterTable;

final class TimeSubmissionMigrationTest extends TestCase
{
    public function testFirstApplicationPreservesARealEarlierWorkingRowWithAnUnknownOriginalRequest(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261202000000_AddSisTimeSubmissionReceipts.php';
        $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']);
        $connection->pdo->exec('CREATE TABLE sis_timesheets (id VARCHAR(26) PRIMARY KEY, employee_id VARCHAR(26), '
            . 'starts_at VARCHAR(40), ends_at VARCHAR(40), status VARCHAR(16), '
            . 'approved_by VARCHAR(26), version INTEGER)');
        $id = EntityId::generate()->value;
        $statement = $connection->pdo->prepare('INSERT INTO sis_timesheets VALUES (?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$id, EntityId::generate()->value, '2026-08-11 09:00:00', '2026-08-11 10:00:00',
            'pending', null, 0]);
        $before = $connection->pdo->query('SELECT * FROM sis_timesheets')->fetch(\PDO::FETCH_ASSOC);
        $migration = new \AddSisTimeSubmissionReceipts('20261202000000');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($connection, 'migration'),
        ]));
        $migration->up();
        $after = $connection->pdo->query('SELECT * FROM sis_timesheets')->fetch(\PDO::FETCH_ASSOC);
        self::assertArrayHasKey('encrypted_submission', $after);
        self::assertNull($after['encrypted_submission']);
        unset($after['encrypted_submission']);
        self::assertSame($before, $after);
    }

    public function testNullableReceiptCompilesForEveryFrameworkDialectWithoutChangingExistingFacts(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261202000000_AddSisTimeSubmissionReceipts.php';
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $definitions = [];
            $schema = $this->createStub(Schema::class);
            $schema->method('getColumns')->willReturn([]);
            $schema->method('alter')->willReturnCallback(static function (
                string $name,
                callable $callback
            ) use (
                &$definitions,
            ): void {
                $table = new AlterTable($name);
                $callback($table);
                $definitions[] = $table;
            });
            $connection = $this->createStub(Connection::class);
            $connection->method('getSchema')->willReturn($schema);
            $connection->method('quoteIdentifier')->willReturnCallback(static fn(string $s): string => '"' . $s . '"');
            $migration = new \AddSisTimeSubmissionReceipts('20261202000000');
            $migration->setObjectMap(new ArrayObject([
                'phpmig.adapter' => new DbalMigrationAdapter($connection, 'migration'),
            ]));
            $migration->up();
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $sql = json_encode(new $compiler($connection)->alter($definitions[0]), JSON_THROW_ON_ERROR);
            self::assertCount(1, $definitions);
            self::assertStringContainsString('encrypted_submission', $sql);
            self::assertDoesNotMatchRegularExpression('/NOT NULL|DROP |DELETE FROM|UPDATE |INSERT INTO/i', $sql);
        }
    }

    public function testRerunPreservesUnknownEarlierSubmissionAndOriginalProtectedReceipt(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        $s = new \SisFixture();
        $employee = $s->timesheetService()->addEmployee($s->student()->personId, 'Fictional employee');
        foreach ([null, 'fictional existing protected bytes'] as $i => $sealed) {
            $s->sql->insert('sis_timesheets', ['id' => EntityId::generate()->value, 'employee_id' => $employee->value,
                'starts_at' => '2026-08-11 09:00:00', 'ends_at' => '2026-08-11 10:00:00',
                'status' => $i === 0 ? 'rejected' : 'pending', 'approved_by' => null, 'version' => $i === 0 ? 1 : 0,
                'encrypted_submission' => $sealed]);
        }
        $tables = ['sis_timesheets', 'sis_history_events', 'sis_access_role_permissions'];
        $before = array_map($s->sql->rows(...), $tables);
        $migration = new \AddSisTimeSubmissionReceipts('20261202000000');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
        ]));
        $migration->up();
        $migration->up();
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
    }
}
