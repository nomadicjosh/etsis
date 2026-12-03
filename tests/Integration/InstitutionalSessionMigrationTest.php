<?php

declare(strict_types=1);

namespace Tests\Integration;

use ArrayObject;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\LoginSession;
use Infrastructure\Security\SqlLoginSessionRepository;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\{Connection, Schema\AlterTable};
use SisFixture;

final class InstitutionalSessionMigrationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    public function testOriginalSignInHeadersAreExplicitlyProtectedWithoutRewritingTheirFacts(): void
    {
        $s = new SisFixture();
        $repository = new SqlLoginSessionRepository($s->sql, $s->dropCipher);
        $id = EntityId::generate();
        $repository->add(new LoginSession(
            $id,
            $s->access->actor,
            hash('sha256', 'fictional-existing-cookie'),
            hash('sha256', 'fictional-existing-credentials'),
            $s->clock->now()->getTimestamp() + 600,
            $s->clock->now()->getTimestamp()
        ));
        $s->sql->update('sis_login_sessions', ['protected_auth' => null], ['id' => $id->value]);
        $original = $s->sql->one('sis_login_sessions', ['id' => $id->value]);
        $events = $s->sql->rows('sis_history_events');
        $migration = new \AddSisInstitutionalLoginSessions('20261202000007');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
            MessageCipher::class => $s->dropCipher]));
        $migration->up();
        $converted = $s->sql->one('sis_login_sessions', ['id' => $id->value]);
        self::assertNotEmpty($converted['protected_auth']);
        $compare = $converted;
        $compare['protected_auth'] = null;
        self::assertSame($original, $compare);
        self::assertSame($id->value, $repository->byId($id)->id->value);
        $migration->up();
        self::assertSame($converted, $s->sql->one('sis_login_sessions', ['id' => $id->value]));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $s->sql->update('sis_login_sessions', ['protected_auth' => null], ['id' => $id->value]);
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
        ]));
        try {
            $migration->up();
            self::fail('An unprotected inventory was converted without its original key.');
        } catch (\LogicException) {
            self::assertSame($original, $s->sql->one('sis_login_sessions', ['id' => $id->value]));
        }
    }

    public function testSessionSupportColumnsCompileWithoutReplacingHistoryAcrossAllFrameworkDialects(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261202000007_AddSisInstitutionalLoginSessions.php';
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $connection = $this->createStub(Connection::class);
            $connection->method('quoteIdentifier')->willReturnCallback(
                static fn(string $id): string => '"' . $id . '"'
            );
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            foreach (['method' => 'auth_method', 'protection' => 'protected_auth'] as $method => $column) {
                $table = new AlterTable('sis_login_sessions');
                \AddSisInstitutionalLoginSessions::$method($table);
                $sql = json_encode(new $compiler($connection)->alter($table), JSON_THROW_ON_ERROR);
                self::assertStringContainsString($column, $sql, $dialect);
                self::assertDoesNotMatchRegularExpression('/DROP |DELETE FROM|AUTO_INCREMENT|IDENTITY/i', $sql);
            }
        }
    }
}
