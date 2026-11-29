<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

final class IsirCoordinationMigrationTest extends TestCase
{
    public function testAllFiveDialectsCompileAndRepeatedInstallationPreservesOriginalFactsAndIndexStatus(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261128000016_AddSisIsirPersonLinks.php';
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $db = $this->createStub(Connection::class);
            $db->method('quoteIdentifier')->willReturnCallback(static fn(string $name): string => '"' . $name . '"');
            $class = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $create = new CreateTable('sis_isir_person_links');
            \AddSisIsirPersonLinks::links($create);
            $alter = new AlterTable('sis_isir_applications');
            \AddSisIsirPersonLinks::marker($alter);
            $compiler = new $class($db);
            $sql = json_encode([$compiler->create($create), $compiler->alter($alter)], JSON_THROW_ON_ERROR);
            self::assertStringContainsString('people_indexed', $sql);
            self::assertStringContainsString('person_id', $sql);
            self::assertDoesNotMatchRegularExpression('/DROP |DELETE FROM|AUTO_INCREMENT/i', $sql);
        }
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        $f = new \Tests\Support\IsirFixture();
        $f->service->receive($f::source());
        $f->sis->sql->execute('UPDATE sis_isir_applications SET people_indexed = 0');
        $tables = ['sis_isir_applications', 'sis_isir_person_links', 'sis_history_events', 'sis_history_streams',
            'sis_access_user_permissions'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $f->sis->sql->rows($table);
        }
        $m = new \AddSisIsirPersonLinks('20261128000016');
        $m->setObjectMap(new \ArrayObject(['phpmig.adapter' =>
            new \Infrastructure\Persistence\DatabaseMigrationAdapter($f->sis->connection, 'migration')]));
        $m->up();
        $m->up();
        foreach ($tables as $table) {
            self::assertSame($before[$table], $f->sis->sql->rows($table));
        }
    }
}
