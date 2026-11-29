<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema\CreateTable;

final class NotificationEmailMigrationTest extends TestCase
{
    public function testFiveDialectsCompileAndRepeatedMigrationPreservesExistingConsentAndJobs(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261129000002_CreateSisNotificationEmails.php';
        $stub = $this->createStub(Connection::class);
        $stub->method('quoteIdentifier')->willReturnCallback(static fn (string $s): string => '"' . $s . '"');
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            foreach (['preferences', 'jobs'] as $definition) {
                $t = new CreateTable('fictional_notification_email');
                \CreateSisNotificationEmails::{$definition}($t);
                $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
                $sql = json_encode(new $compiler($stub)->create($t), JSON_THROW_ON_ERROR);
                self::assertStringContainsString('CREATE TABLE', $sql);
                self::assertDoesNotMatchRegularExpression('/DROP |DELETE FROM|UPDATE |COLLATE|AUTO_INCREMENT/i', $sql);
                self::assertStringNotContainsString('sis_history_events', $sql);
                if ($definition === 'jobs') {
                    self::assertStringContainsString('sne_notice_unique', $sql);
                }
            }
        }
        $db = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']);
        $migration = new \CreateSisNotificationEmails('20261129000002');
        $migration->setObjectMap(new \ArrayObject(['phpmig.adapter' => new DbalMigrationAdapter($db, 'migration')]));
        $migration->up();
        $db->pdo->exec("INSERT INTO sis_notification_email_preferences VALUES ('01K00000000000000000000001', "
            . "'01K00000000000000000000002', 1, 0, NULL)");
        $db->pdo->exec("INSERT INTO sis_notification_emails VALUES ('01K00000000000000000000003', "
            . "'01K00000000000000000000001', '01K00000000000000000000002', 'admissions', "
            . "'01K00000000000000000000004', 1, 1, 1, 'queued', '01K00000000000000000000005', 0, 0)");
        $before = array_map(static fn (string $table): array => $db->pdo->query('SELECT * FROM ' . $table)
            ->fetchAll(\PDO::FETCH_ASSOC), ['sis_notification_email_preferences', 'sis_notification_emails']);
        $migration->up();
        self::assertSame($before, array_map(
            static fn (string $table): array => $db->pdo->query('SELECT * FROM ' . $table)->fetchAll(\PDO::FETCH_ASSOC),
            ['sis_notification_email_preferences', 'sis_notification_emails'],
        ));
    }
}
