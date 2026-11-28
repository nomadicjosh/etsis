<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;
use Tests\Support\AidFixture;

final class InstitutionalAidMigrationTest extends TestCase
{
    public function testPortableDefinitionsAndRepeatedMigrationPreserveFinancialFactsAndPermissionGrants(): void
    {
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261128000008_CreateSisInstitutionalAid.php";
        foreach (
            ["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"] as $dialect
        ) {
            $db = $this->createStub(Connection::class);
            $db->method("quoteIdentifier")->willReturnCallback(
                static fn(string $v): string => '"' . $v . '"',
            );
            $compiler = "Qubus\\Expressive\\Schema\\Compiler\\" . $dialect;
            foreach (["funds", "packages"] as $method) {
                $t = new CreateTable("sis_aid_" . $method);
                \CreateSisInstitutionalAid::$method($t);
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
        require_once dirname(__DIR__) . "/Support/AidFixture.php";
        $f = new AidFixture();
        $f->offer();
        $s = $f->g->sis;
        $tables = [
            "sis_history_events",
            "sis_aid_funds",
            "sis_aid_packages",
            "sis_access_user_permissions",
        ];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $s->sql->rows($table);
        }
        $m = new \CreateSisInstitutionalAid("20261128000008");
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
