<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class InstitutionalSsoSettingsMigrationTest extends TestCase
{
    public function testOperationalSettingsAndReceiptsCompileAcrossAllFrameworkDialects(): void
    {
        require_once dirname(__DIR__, 2)
        . '/database/migrations/20261202000004_CreateSisInstitutionalSignInSettings.php';
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $connection = $this->createStub(Connection::class);
            $connection->method('quoteIdentifier')->willReturnCallback(
                static fn(string $id): string => '"' . $id . '"'
            );
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            foreach (['settings' => 'sis_sso_settings', 'receipts' => 'sis_sso_setting_receipts'] as $method => $name) {
                $table = new CreateTable($name);
                \CreateSisInstitutionalSignInSettings::$method($table);
                $sql = json_encode(new $compiler($connection)->create($table), JSON_THROW_ON_ERROR);
                self::assertStringContainsString('PRIMARY KEY', $sql, $dialect);
                self::assertStringContainsString('protected_data', $sql);
                self::assertDoesNotMatchRegularExpression('/AUTO_INCREMENT|IDENTITY|DROP |DELETE FROM/i', $sql);
            }
        }
    }
}
