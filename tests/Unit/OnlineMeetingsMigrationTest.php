<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class OnlineMeetingsMigrationTest extends TestCase
{
    public function testOnlineMeetingSchemaCompilesAcrossFivePdoDialects(): void
    {
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261129000004_CreateSisOnlineMeetings.php";
        require_once dirname(__DIR__, 2) .
        "/database/migrations/20261129000005_CreateSisOnlineMeetingHosts.php";
        foreach (
            ["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"] as $dialect
        ) {
            $db = $this->createStub(Connection::class);
            $db->method("quoteIdentifier")->willReturnCallback(
                static fn($id) => '"' . $id . '"',
            );
            $compiler = "Qubus\\Expressive\\Schema\\Compiler\\" . $dialect;
            $compiler = new $compiler($db);
            $hosts = new CreateTable("sis_meeting_hosts");
            \CreateSisOnlineMeetingHosts::definition($hosts);
            $hostSql = json_encode(
                $compiler->create($hosts),
                JSON_THROW_ON_ERROR,
            );
            self::assertStringContainsString("host_key", $hostSql);
            self::assertStringContainsString("UNIQUE", $hostSql);

            foreach (["connections", "policies", "meetings"] as $type) {
                $table = new CreateTable("sis_test_" . $type);
                \CreateSisOnlineMeetings::{$type}($table);
                $sql = json_encode(
                    $compiler->create($table),
                    JSON_THROW_ON_ERROR,
                );
                self::assertStringContainsString("PRIMARY KEY", $sql, $dialect);
                self::assertStringContainsString("protected_data", $sql);
                self::assertDoesNotMatchRegularExpression(
                    "/DROP |DELETE FROM|UPDATE |INSERT INTO/i",
                    $sql,
                );
            }
        }
    }
}
