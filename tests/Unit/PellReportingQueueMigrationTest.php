<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlPellAwardRepository;
use Infrastructure\Persistence\SqlRecords;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

final class PellReportingQueueMigrationTest extends TestCase
{
    private function migration(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261202000002_AddSisPellReportingQueueIndex.php';
    }

    public function testTheIndexCompilesForEverySupportedDialectWithoutAddingFinancialStorage(): void
    {
        $this->migration();
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $driver) {
            $connection = $this->createStub(Connection::class);
            $connection->method('quoteIdentifier')->willReturnCallback(static fn(string $name): string =>
                match ($driver) {
                    'MySQL' => '`' . $name . '`', 'SQLServer' => '[' . $name . ']', default => '"' . $name . '"',
                });
            $table = new AlterTable('sis_pell_awards');
            \AddSisPellReportingQueueIndex::queue($table);
            $class = 'Qubus\\Expressive\\Schema\\Compiler\\' . $driver;
            $statements = new $class($connection)->alter($table);
            self::assertCount(1, $statements);
            self::assertSame([], $statements[0]['params']);
            self::assertStringContainsString('pell_reporting_page', $statements[0]['sql']);
            self::assertStringContainsString('year', $statements[0]['sql']);
            self::assertStringContainsString('id', $statements[0]['sql']);
            foreach (['CREATE TABLE', 'INSERT', 'UPDATE', 'DELETE', 'payload', 'trans('] as $absent) {
                self::assertStringNotContainsString($absent, $statements[0]['sql']);
            }
        }
    }

    public function testActualMigrationAndRepositoryBoundYearCursorAndLookaheadWithTheInstalledIndex(): void
    {
        $this->migration();
        $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']);
        $connection->getSchema()->create('sis_pell_awards', static function (CreateTable $table): void {
            $table->string('id', 26)->primary()->notNull();
            $table->integer('year')->notNull();
        });
        $migration = new \AddSisPellReportingQueueIndex('20261202000002');
        $migration->setObjectMap(new \ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($connection, 'test_migrations'),
        ]));
        $migration->up();
        $sql = new SqlRecords($connection->queryBuilder());
        $id = static fn(int $n): string => str_pad((string) $n, 26, '0', STR_PAD_LEFT);
        // These are routing/query fixtures only, never invented protected award decisions.
        foreach (range(1, 13) as $n) {
            $sql->insert('sis_pell_awards', ['id' => $id($n), 'year' => $n === 1 ? 2026 : 2027]);
        }
        $repository = new SqlPellAwardRepository($sql);
        $first = $repository->page(2027);
        self::assertCount(11, $first);
        self::assertSame($id(2), $first[0]['id']);
        self::assertSame($id(11), $first[9]['id']);
        self::assertSame([$id(12), $id(13)], array_column($repository->page(2027, new EntityId($id(11))), 'id'));
        self::assertSame($id(1), $repository->page(null)[0]['id']);
        self::assertSame([], $repository->page(2028));
        $plan = $sql->fetch('EXPLAIN QUERY PLAN SELECT * FROM sis_pell_awards ' .
            'WHERE year = ? AND id > ? ORDER BY id LIMIT 11', [2027, $id(11)]);
        self::assertStringContainsString('pell_reporting_page', json_encode($plan, JSON_THROW_ON_ERROR));
    }
}
