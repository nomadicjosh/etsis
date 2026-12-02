<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class PellAwardMigrationTest extends TestCase
{
    public function testRoutingCompilesForAllDriversWithoutPrivateAssessmentAmountsOrPayloads(): void
    {
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261201000002_CreateSisPellAwards.php";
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
            $table = new CreateTable("sis_pell_awards");
            \CreateSisPellAwards::awards($table);
            $sql = json_encode(
                new $class($connection)->create($table),
                JSON_THROW_ON_ERROR,
            );
            self::assertStringContainsString("pell_award_year", $sql);
            self::assertStringContainsString("pell_award_student", $sql);
            self::assertStringNotContainsString("total_minor", $sql);
            self::assertStringNotContainsString("sources", $sql);
            self::assertStringNotContainsString("JSONB", $sql);
        }
    }
}
