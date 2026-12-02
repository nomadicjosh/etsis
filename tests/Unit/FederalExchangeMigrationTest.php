<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class FederalExchangeMigrationTest extends TestCase
{
    public function testUniqueDocumentAndAwardRoutingCompileForEverySupportedDriverWithoutPrivatePayloads(): void
    {
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261201000003_CreateSisFederalExchanges.php";
        foreach (
            ["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"] as $driver
        ) {
            $connection = $this->createStub(Connection::class);
            $connection->method("quoteIdentifier")->willReturnCallback(
                static fn(string $name): string => match ($driver) {
                    "MySQL" => "`" . $name . "`",
                    "SQLServer" => "[" . $name . "]",
                    default => '"' . $name . '"',
                },
            );
            $class = "Qubus\\Expressive\\Schema\\Compiler\\" . $driver;
            $table = new CreateTable("sis_federal_exchanges");
            \CreateSisFederalExchanges::exchanges($table);
            $sql = json_encode(
                new $class($connection)->create($table),
                JSON_THROW_ON_ERROR,
            );
            self::assertStringContainsString("federal_document_identity", $sql);
            self::assertStringContainsString("federal_award_page", $sql);
            foreach (["ssn", "wire", "payload", "JSONB"] as $private) {
                self::assertStringNotContainsString($private, $sql);
            }
        }
    }
}
