<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Tests\Support\NativeQualificationDatabase;
use Tests\Support\WorkflowRecoveryFixture;

/**
 * The harness creates and drops disposable PostgreSQL databases under a longer bound than its 5-second read guard,
 * so a slow disk cannot interrupt a DROP (leaving the database invalid) or fail a CREATE, and the guard returns.
 */
final class NativeQualificationControlTimeoutTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
    }

    public function testAControlStatementMayOutlastTheReadGuardAndTheGuardReturns(): void
    {
        $r = new WorkflowRecoveryFixture();
        try {
            $f = $r->sis;
            if ($f->sql->driver() !== 'pgsql') {
                self::markTestSkipped('The control-statement bound applies to native PostgreSQL qualification.');
            }
            require_once dirname(__DIR__) . '/Support/NativeQualificationDatabase.php';
            $pdo = $f->connection->pdo;
            self::assertSame('5s', $pdo->query('SHOW statement_timeout')->fetchColumn());
            $control = new ReflectionMethod(NativeQualificationDatabase::class, 'controlStatement');
            $started = microtime(true);
            // Longer than the 5-second guard that used to interrupt slow creates and drops.
            $control->invoke(null, $f->connection, 'SELECT pg_sleep(6)');
            self::assertGreaterThan(5.5, microtime(true) - $started);
            self::assertSame('5s', $pdo->query('SHOW statement_timeout')->fetchColumn());
            self::assertSame('120s', NativeQualificationDatabase::CONTROL_STATEMENT_TIMEOUT);
        } finally {
            $r->close();
        }
    }
}
