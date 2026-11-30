<?php

declare(strict_types=1);

namespace Tests\Unit;

use ArrayObject;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

final class OpeningPositionMigrationTest extends TestCase
{
    public function testPortableRoutingAndIndexesPreservePopulatedFactsOnRepeat(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        $s = new \SisFixture();
        $s->finance()->open($s->student()->id, $s->term, 'USD');
        $before = [];
        foreach (
            ['sis_history_events', 'sis_student_accounts', 'sis_account_balances', 'sis_gl_openings',
            'sis_access_permissions', 'sis_access_user_permissions'] as $table
        ) {
            $before[$table] = $s->sql->rows($table);
        }
        $connection = $this->createStub(Connection::class);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn(string $name): string => '"' .
            $name . '"');
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $class = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $compiler = new $class($connection);
            $table = new CreateTable('sis_gl_openings');
            \CreateSisLedgerOpenings::definition($table);
            $create = json_encode($compiler->create($table), JSON_THROW_ON_ERROR);
            self::assertStringContainsString('PRIMARY KEY', strtoupper($create));
            self::assertStringContainsString('sgo_book_page', $create);
            $alter = new AlterTable('sis_student_accounts');
            \CreateSisLedgerOpenings::accountIndex($alter);
            $index = json_encode($compiler->alter($alter), JSON_THROW_ON_ERROR);
            self::assertStringContainsString('ssa_currency_page', $index);
            self::assertDoesNotMatchRegularExpression('/DROP |DELETE FROM|COLLATE|AUTO_INCREMENT/i', $create . $index);
        }
        $migration = new \CreateSisLedgerOpenings('20261130000001');
        $migration->setObjectMap(new ArrayObject(['phpmig.adapter' => new DbalMigrationAdapter(
            $s->connection,
            'test_migrations'
        )]));
        $migration->up();
        $migration->up();
        foreach ($before as $table => $rows) {
            self::assertSame($rows, $s->sql->rows($table));
        }
    }
}
