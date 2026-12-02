<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlFederalExchangeRepository;
use Infrastructure\Persistence\SqlRecords;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

final class FederalExchangeQueueMigrationTest extends TestCase
{
    private function migration(): void
    {
        require_once dirname(__DIR__, 2) .
        '/database/migrations/20261202000001_AddSisFederalExchangeQueueIndex.php';
    }

    public function testTheQueueLookupCompilesThroughEverySupportedSchemaDialectWithoutAddingDataStorage(): void
    {
        $this->migration();
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $driver) {
            $connection = $this->createStub(Connection::class);
            $connection->method('quoteIdentifier')->willReturnCallback(static fn(string $name): string =>
                match ($driver) {
                    'MySQL' => '`' . $name . '`', 'SQLServer' => '[' . $name . ']', default => '"' . $name . '"',
                });
            $table = new AlterTable('sis_federal_exchanges');
            \AddSisFederalExchangeQueueIndex::queue($table);
            $class = 'Qubus\\Expressive\\Schema\\Compiler\\' . $driver;
            $statements = new $class($connection)->alter($table);
            self::assertCount(1, $statements);
            self::assertSame([], $statements[0]['params']);
            $sql = $statements[0]['sql'];
            self::assertStringContainsString('federal_year_page', $sql);
            self::assertStringContainsString('year', $sql);
            self::assertStringContainsString('id', $sql);
            foreach (['CREATE TABLE', 'INSERT', 'UPDATE', 'DELETE', 'payload', 'wire', 'trans('] as $absent) {
                self::assertStringNotContainsString($absent, $sql);
            }
        }
    }

    public function testActualSqliteMigrationSupportsTheRepositoryYearAndCursorPredicate(): void
    {
        $this->migration();
        $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']);
        $connection->getSchema()->create('sis_federal_exchanges', static function (CreateTable $table): void {
            $table->string('id', 26)->primary()->notNull();
            $table->integer('year')->notNull();
        });
        $migration = new \AddSisFederalExchangeQueueIndex('20261202000001');
        $migration->setObjectMap(new \ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($connection, 'test_migrations'),
        ]));
        $migration->up();
        // Routing-header query fixtures only; these rows never stand in for protected financial history.
        $sql = new SqlRecords($connection->queryBuilder());
        foreach ([1 => 2026, 2 => 2027, 3 => 2027] as $number => $year) {
            $sql->insert('sis_federal_exchanges', ['id' => str_pad((string) $number, 26, '0', STR_PAD_LEFT),
                'year' => $year]);
        }
        $after = new EntityId(str_pad('2', 26, '0', STR_PAD_LEFT));
        $rows = new SqlFederalExchangeRepository($sql)->page(2027, $after);
        self::assertSame([str_pad('3', 26, '0', STR_PAD_LEFT)], array_column($rows, 'id'));
        $plan = $sql->fetch('EXPLAIN QUERY PLAN SELECT * FROM sis_federal_exchanges ' .
            'WHERE year = ? AND id > ? ORDER BY id LIMIT 11', [2027, $after->value]);
        self::assertStringContainsString('federal_year_page', json_encode($plan, JSON_THROW_ON_ERROR));
    }
}
