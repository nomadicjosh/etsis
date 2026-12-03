<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class InstitutionalAttemptMigrationTest extends TestCase
{
    public function testTemporaryAttemptSchemaCompilesAcrossEveryFrameworkDialect(): void
    {
        require_once dirname(__DIR__, 2)
        . '/database/migrations/20261202000006_CreateSisInstitutionalLoginAttempts.php';
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $connection = $this->createStub(Connection::class);
            $connection->method('quoteIdentifier')->willReturnCallback(
                static fn(string $id): string => '"' . $id . '"'
            );
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $table = new CreateTable('sis_sso_attempts');
            \CreateSisInstitutionalLoginAttempts::attempts($table);
            $sql = json_encode(new $compiler($connection)->create($table), JSON_THROW_ON_ERROR);
            foreach (
                ['PRIMARY KEY', 'protected_data', 'sso_attempt_state_uq', 'sso_attempt_browser_uq',
                'sso_attempt_expiry_idx', 'sso_attempt_settings_fk', 'consumed'] as $required
            ) {
                self::assertStringContainsString($required, $sql, $dialect);
            }
            self::assertDoesNotMatchRegularExpression('/AUTO_INCREMENT|IDENTITY|DROP |DELETE FROM/i', $sql);
        }
    }
}
