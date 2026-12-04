<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class GraduationUpdatesMigrationTest extends TestCase
{
    public function testDisposableGraduationReferencesCompileAcrossFiveDialectsWithoutBackfillOrPrivatePayloads(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261203000001_CreateSisGraduationUpdates.php';
        $table = new CreateTable('sis_graduation_updates');
        \CreateSisGraduationUpdates::define($table);
        $connection = $this->createStub(Connection::class);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn (string $id): string => '"' . $id . '"');
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $sql = json_encode(new $compiler($connection)->create($table), JSON_THROW_ON_ERROR);
            self::assertStringContainsString('CREATE TABLE', $sql);
            foreach (['sgnu_pursuit_unique', 'sgnu_owner_page', 'sgnu_owner_all', 'CASCADE'] as $required) {
                self::assertStringContainsString($required, $sql);
            }
            self::assertDoesNotMatchRegularExpression(
                '/INSERT INTO|UPDATE |DELETE FROM|AUTO_INCREMENT|COLLATE|information_schema/i',
                $sql
            );
            foreach (['sis_history_events', 'payload', 'reason', 'policy_reference', 'graduation_title'] as $private) {
                self::assertStringNotContainsString($private, $sql);
            }
        }
    }
}
