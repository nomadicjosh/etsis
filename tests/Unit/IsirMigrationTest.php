<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class IsirMigrationTest extends TestCase
{
    public function testPortableDefinitionsAndRepeatedMigrationPreserveFinancialFactsAndPermissionGrants(): void
    {
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261128000009_CreateSisIsirIntake.php";
        foreach (
            ["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"] as $dialect
        ) {
            $db = $this->createStub(Connection::class);
            $db->method("quoteIdentifier")->willReturnCallback(
                static fn(string $v): string => '"' . $v . '"',
            );
            $compiler = "Qubus\\Expressive\\Schema\\Compiler\\" . $dialect;
            foreach (["applications"] as $method) {
                $t = new CreateTable("sis_isir_" . $method);
                \CreateSisIsirIntake::$method($t);
                $sql = json_encode(
                    new $compiler($db)->create($t),
                    JSON_THROW_ON_ERROR,
                );
                self::assertStringContainsString("source_hash", $sql);
                self::assertDoesNotMatchRegularExpression(
                    "/DROP |DELETE FROM|AUTO_INCREMENT/i",
                    $sql,
                );
            }
        }
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        $f = new \Tests\Support\IsirFixture();
        $f->service->receive($f::source());
        $s = $f->sis;
        $tables = ['sis_history_events', 'sis_isir_applications', 'sis_access_user_permissions',
            'sis_access_permissions', 'sis_access_implications'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $s->sql->rows($table);
        }
        $m = new \CreateSisIsirIntake("20261128000009");
        $m->setObjectMap(
            new \ArrayObject([
                "phpmig.adapter" => new \Infrastructure\Persistence\DatabaseMigrationAdapter(
                    $s->connection,
                    "migration",
                ),
            ]),
        );
        $m->up();
        $m->up();
        foreach ($tables as $table) {
            self::assertSame($before[$table], $s->sql->rows($table));
        }
    }
}
