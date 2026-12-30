<?php

declare(strict_types=1);

namespace Tests\Unit;

use ArrayObject;
use LogicException;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema\CreateTable;

final class OpeningBalanceImportsMigrationTest extends TestCase
{
    public function testPortableUlidTableRepeatsSafelyAndRefusesLossyRollback(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        $f = new \SisFixture();
        $connection = $this->createStub(Connection::class);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn(string $s): string => '"' . $s . '"');
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $table = new CreateTable('sis_opening_balance_imports');
            \CreateSisOpeningBalanceImports::imports($table);
            $sql = json_encode(new $compiler($connection)->create($table), JSON_THROW_ON_ERROR);
            self::assertStringContainsString('PRIMARY KEY', strtoupper($sql));
            self::assertDoesNotMatchRegularExpression(
                '/DROP |DELETE FROM|AUTO_INCREMENT|SERIAL|IDENTITY|COLLATE/i',
                $sql,
            );
        }
        $migration = new \CreateSisOpeningBalanceImports('20261229000008');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($f->connection, 'test_migrations'),
        ]));
        $events = $f->sql->rows('sis_history_events');
        $migration->up();
        $migration->up();
        self::assertSame($events, $f->sql->rows('sis_history_events'));
        self::assertSame([], $f->sql->rows('sis_opening_balance_imports'));
        $this->expectException(LogicException::class);
        $migration->down();
    }
}
