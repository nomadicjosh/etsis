<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema\AlterTable;

final class BankPaymentMigrationTest extends TestCase
{
    public function testFiveDialectsCompileAndPopulatedRepeatPreservesOriginalPaymentFields(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261129000001_AddSisBankPaymentIntent.php';
        $stub = $this->createStub(Connection::class);
        $stub->method('quoteIdentifier')->willReturnCallback(static fn(string $s): string => '"' . $s . '"');
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $t = new AlterTable('sis_portal_payments');
            \AddSisBankPaymentIntent::intent($t);
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $sql = json_encode(new $compiler($stub)->alter($t), JSON_THROW_ON_ERROR);
            self::assertStringContainsString('provider_intent', $sql);
            self::assertStringContainsString('portal_payment_provider_intent', $sql);
            self::assertDoesNotMatchRegularExpression('/DROP |DELETE FROM|UPDATE |COLLATE/i', $sql);
        }
        $db = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']);
        $db->pdo->exec('CREATE TABLE sis_portal_payments (id VARCHAR(26) PRIMARY KEY, amount_minor INTEGER)');
        $db->pdo->exec("INSERT INTO sis_portal_payments VALUES ('00000000000000000000000001', 12345)");
        $before = $db->pdo->query('SELECT * FROM sis_portal_payments')->fetchAll(\PDO::FETCH_ASSOC);
        $m = new \AddSisBankPaymentIntent('20261129000001');
        $m->setObjectMap(new \ArrayObject(['phpmig.adapter' => new DbalMigrationAdapter($db, 'migration')]));
        $m->up();
        $m->up();
        self::assertSame(
            $before,
            $db->pdo->query('SELECT id, amount_minor FROM sis_portal_payments')->fetchAll(\PDO::FETCH_ASSOC)
        );
        self::assertNull($db->pdo->query('SELECT provider_intent FROM sis_portal_payments')->fetchColumn());
    }
}
