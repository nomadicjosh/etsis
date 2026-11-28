<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Schema\CreateTable;

final class ProcessorSettlementMigrationTest extends TestCase
{
    public function testPortableSchemaAndRepeatedSetupPreserveExistingFactsAndGrantNoRoles(): void
    {
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261128000006_CreateSisProcessorSettlements.php";
        foreach (
            ["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"] as $dialect
        ) {
            $db = $this->createStub(Connection::class);
            $db->method("quoteIdentifier")->willReturnCallback(
                static fn(string $v): string => '"' . $v . '"',
            );
            $class = "Qubus\\Expressive\\Schema\\Compiler\\" . $dialect;
            $t = new CreateTable("sis_processor_settlements");
            \CreateSisProcessorSettlements::table($t);
            $sql = json_encode(
                new $class($db)->create($t),
                JSON_THROW_ON_ERROR,
            );
            self::assertStringContainsString("source_hash", $sql);
            self::assertDoesNotMatchRegularExpression(
                "/DROP |DELETE FROM|AUTO_INCREMENT/i",
                $sql,
            );
        }
        $db = new Sqlite([
            "dsn" => "sqlite::memory:",
            "driver" => "pdo_sqlite",
        ]);
        $db->pdo->exec(
            "CREATE TABLE sis_access_permissions (id VARCHAR(26) PRIMARY KEY, name TEXT UNIQUE, " .
                "description TEXT, is_system INTEGER)",
        );
        $db->pdo->exec(
            "CREATE TABLE sis_access_implications (id VARCHAR(26) PRIMARY KEY, ancestor_id TEXT, descendant_id TEXT)",
        );
        $db->pdo->exec(
            "INSERT INTO sis_access_permissions VALUES " .
                "('00000000000000000000000001', 'fictional:existing', 'Original definition', 1)",
        );
        $before = $db->pdo
            ->query("SELECT * FROM sis_access_permissions")
            ->fetchAll(\PDO::FETCH_ASSOC);
        $m = new \CreateSisProcessorSettlements("20261128000006");
        $m->setObjectMap(
            new \ArrayObject([
                "phpmig.adapter" => new \Infrastructure\Persistence\DatabaseMigrationAdapter(
                    $db,
                    "migration",
                ),
            ]),
        );
        $m->up();
        $insert = $db->pdo->prepare(
            "INSERT INTO sis_processor_settlements VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        );
        foreach (
            ["00000000000000000000000002", "00000000000000000000000003"] as $id
        ) {
            $insert->execute([
                $id,
                1,
                "00000000000000000000000004",
                str_repeat("a", 64),
                "USD",
                "payment_fee",
                "reconcile",
                null,
            ]);
        }
        $records = $db->pdo
            ->query("SELECT * FROM sis_processor_settlements ORDER BY id")
            ->fetchAll(\PDO::FETCH_ASSOC);
        $first = $db->pdo
            ->query("SELECT * FROM sis_access_permissions ORDER BY id")
            ->fetchAll(\PDO::FETCH_ASSOC);
        $m->up();
        self::assertSame(
            $first,
            $db->pdo
                ->query("SELECT * FROM sis_access_permissions ORDER BY id")
                ->fetchAll(\PDO::FETCH_ASSOC),
        );
        self::assertContains($before[0], $first);
        self::assertSame(2, count($first));
        self::assertSame(
            1,
            (int) $db->pdo
                ->query("SELECT COUNT(*) FROM sis_access_implications")
                ->fetchColumn(),
        );
        self::assertSame(
            2,
            (int) $db->pdo
                ->query("SELECT COUNT(*) FROM sis_processor_settlements")
                ->fetchColumn(),
        );
        self::assertSame(
            $records,
            $db->pdo
                ->query("SELECT * FROM sis_processor_settlements ORDER BY id")
                ->fetchAll(\PDO::FETCH_ASSOC),
        );
        $this->expectException(\LogicException::class);
        $m->down();
    }
}
