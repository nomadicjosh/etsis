<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

final class PaymentSharingMigrationTest extends TestCase
{
    public function testPortableDefinitionsAndAnExistingPaidCheckoutSurviveRepeatedSetup(): void
    {
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261128000005_CreateSisPaymentSharing.php";
        $tables = [
            "sis_payer_links" => "links",
            "sis_payment_checkouts" => "checkouts",
            "sis_payment_receipts" => "receipts",
        ];
        foreach (
            ["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"] as $dialect
        ) {
            $connection = $this->createStub(Connection::class);
            $connection
                ->method("quoteIdentifier")
                ->willReturnCallback(
                    static fn(string $v): string => '"' . $v . '"',
                );
            $class = "Qubus\\Expressive\\Schema\\Compiler\\" . $dialect;
            $compiler = new $class($connection);
            foreach ($tables as $name => $method) {
                $table = new CreateTable($name);
                \CreateSisPaymentSharing::$method($table);
                $sql = json_encode(
                    $compiler->create($table),
                    JSON_THROW_ON_ERROR,
                );
                self::assertStringContainsString($name, $sql);
                self::assertDoesNotMatchRegularExpression(
                    "/DROP |DELETE FROM|AUTO_INCREMENT/i",
                    $sql,
                );
            }
            $alter = new AlterTable("sis_portal_payments");
            $alter->string("context_event_id", 26);
            $alter->string("payer_link_id", 26);
            self::assertStringContainsString(
                "payer_link_id",
                json_encode($compiler->alter($alter), JSON_THROW_ON_ERROR),
            );
        }
        $db = new Sqlite([
            "dsn" => "sqlite::memory:",
            "driver" => "pdo_sqlite",
        ]);
        $db->pdo->exec(
            "CREATE TABLE sis_portal_payments (id VARCHAR(26) PRIMARY KEY, session_id VARCHAR(191), "
            . "status VARCHAR(16), amount_minor INTEGER, currency VARCHAR(3))",
        );
        $db->pdo->exec(
            "INSERT INTO sis_portal_payments VALUES "
            . "('00000000000000000000000001', 'cs_fictional_original', 'paid', 12345, 'USD')",
        );
        $before = $db->pdo
            ->query("SELECT * FROM sis_portal_payments")
            ->fetch(\PDO::FETCH_ASSOC);
        $migration = new \CreateSisPaymentSharing("payment-sharing");
        $migration->setObjectMap(
            new \ArrayObject([
                "phpmig.adapter" => new \Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter(
                    $db,
                    "migration",
                ),
            ]),
        );
        $migration->up();
        $migration->up();
        $after = $db->pdo
            ->query("SELECT * FROM sis_portal_payments")
            ->fetch(\PDO::FETCH_ASSOC);
        self::assertSame($before, array_intersect_key($after, $before));
        self::assertNull($after["context_event_id"]);
        self::assertNull($after["payer_link_id"]);
        foreach (array_keys($tables) as $name) {
            self::assertSame(
                0,
                (int) $db->pdo
                    ->query("SELECT COUNT(*) FROM " . $name)
                    ->fetchColumn(),
            );
        }
        $this->expectException(\LogicException::class);
        $migration->down();
    }
}
