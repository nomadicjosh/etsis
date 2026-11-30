<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Communications\Enum\CampaignChannel;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema\CreateTable;
use Tests\Support\SmsFixture;

final class SmsMigrationTest extends TestCase
{
    public function testFiveDialectsCompileAndRerunPreservesRealConsentAndDeliverySupport(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261130000002_CreateSisSmsMessaging.php';
        require_once dirname(__DIR__) . '/Support/SmsFixture.php';
        $stub = $this->createStub(Connection::class);
        $stub->method('quoteIdentifier')->willReturnCallback(static fn (string $value): string => '"' . $value . '"');
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            foreach (['settings', 'preferences', 'deliveries'] as $definition) {
                $table = new CreateTable('fictional_sms');
                \CreateSisSmsMessaging::{$definition}($table);
                $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
                $sql = json_encode(new $compiler($stub)->create($table), JSON_THROW_ON_ERROR);
                self::assertStringContainsString('CREATE TABLE', $sql);
                self::assertDoesNotMatchRegularExpression('/COLLATE|AUTO_INCREMENT|DROP TABLE/i', $sql);
            }
        }
        $f = new SmsFixture();
        $f->verify();
        $f->asStaff();
        $message = $f->campaigns()->create('Fictional notice', 'Open your account.', CampaignChannel::Sms);
        $review = $f->campaigns()->reviewRecipients($message->id, [$f->owner], 0);
        $f->campaigns()->queue($message->id, [$f->owner], 0, $review['sms_review']);
        $tables = ['sis_sms_settings', 'sis_sms_preferences', 'sis_sms_deliveries', 'sis_history_events'];
        $before = array_map(fn (string $table): array => $f->sis->sql->rows($table), $tables);
        $migration = new \CreateSisSmsMessaging('20261130000002');
        $migration->setObjectMap(new \ArrayObject(['phpmig.adapter' => new DbalMigrationAdapter(
            $f->sis->connection,
            'test_migrations'
        )]));
        $migration->up();
        self::assertSame($before, array_map(fn (string $table): array => $f->sis->sql->rows($table), $tables));
    }
}
