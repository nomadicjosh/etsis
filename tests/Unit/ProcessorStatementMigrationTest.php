<?php

declare(strict_types=1);

namespace Tests\Unit;

use Infrastructure\Persistence\DatabaseMigrationAdapter;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Schema\CreateTable;

final class ProcessorStatementMigrationTest extends TestCase
{
    public function testFivePortableCompilersAndRepeatedSetupPreserveEncryptedWorkingRecords(): void
    {
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261128000007_CreateSisProcessorStatements.php";
        foreach (
            ["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"] as $dialect
        ) {
            $db = $this->createStub(Connection::class);
            $db->method("quoteIdentifier")->willReturnCallback(
                static fn(string $v): string => '"' . $v . '"',
            );
            $class = "Qubus\\Expressive\\Schema\\Compiler\\" . $dialect;
            $t = new CreateTable("sis_processor_statements");
            \CreateSisProcessorStatements::table($t);
            $sql = json_encode(
                new $class($db)->create($t),
                JSON_THROW_ON_ERROR,
            );
            self::assertStringContainsString("encrypted_payload", $sql);
            self::assertDoesNotMatchRegularExpression(
                "/DROP |DELETE FROM|AUTO_INCREMENT/i",
                $sql,
            );
        }
        $db = new Sqlite([
            "dsn" => "sqlite::memory:",
            "driver" => "pdo_sqlite",
        ]);
        $m = new \CreateSisProcessorStatements("20261128000007");
        $m->setObjectMap(
            new \ArrayObject([
                "phpmig.adapter" => new DatabaseMigrationAdapter(
                    $db,
                    "migration",
                ),
            ]),
        );
        $m->up();
        $db->pdo->exec(
            "INSERT INTO sis_processor_statements VALUES ('00000000000000000000000001'," .
                "'00000000000000000000000002', 1, 'fictional-hash', 'fictional-encrypted-artifact')",
        );
        $before = $db->pdo
            ->query("SELECT * FROM sis_processor_statements")
            ->fetchAll(\PDO::FETCH_ASSOC);
        $m->up();
        self::assertSame(
            $before,
            $db->pdo
                ->query("SELECT * FROM sis_processor_statements")
                ->fetchAll(\PDO::FETCH_ASSOC),
        );
    }
}
