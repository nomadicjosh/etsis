<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Registration\GraduateRegistrationPolicy;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlDropPolicyRepository;
use Infrastructure\Persistence\Repository\SqlGraduateRegistrationPolicyState;
use Infrastructure\Persistence\Repository\SqlRegistrationWindowRepository;
use Infrastructure\Persistence\SqlRecords;
use Infrastructure\Persistence\SqlRowLock;
use LogicException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\NativeQualificationDatabase;
use Tests\Support\WorkflowRecoveryFixture;

/** Shared row locks: readers of a policy row proceed together, and its writer waits for every reader to commit. */
final class SharedRowLockTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
    }

    public function testEachEngineSpellsTheSharedLockAndKeepsTheExclusiveOne(): void
    {
        self::assertSame(
            'SELECT "id" FROM "t" WHERE "id" = ? FOR SHARE',
            SqlRowLock::select('"t"', '"id"', 'pgsql', shared: true),
        );
        self::assertSame(
            'SELECT * FROM `t` WHERE `id` = ? LOCK IN SHARE MODE',
            SqlRowLock::select('`t`', '`id`', 'mysql', allColumns: true, shared: true),
        );
        self::assertSame(
            'SELECT [id] FROM [t] WITH (HOLDLOCK, ROWLOCK) WHERE [id] = ?',
            SqlRowLock::select('[t]', '[id]', 'sqlsrv', shared: true),
        );
        self::assertSame(
            'SELECT "id" FROM "t" WHERE "id" = ?',
            SqlRowLock::select('"t"', '"id"', 'sqlite', shared: true),
        );
        // Oracle has no shared row lock; it keeps the exclusive form rather than reading without one.
        self::assertSame(
            'SELECT id FROM t WHERE id = ? FOR UPDATE',
            SqlRowLock::select('t', 'id', 'oci', shared: true),
        );
        self::assertSame('SELECT "id" FROM "t" WHERE "id" = ? FOR UPDATE', SqlRowLock::select('"t"', '"id"', 'pgsql'));
        self::assertSame('SELECT `id` FROM `t` WHERE `id` = ? FOR UPDATE', SqlRowLock::select('`t`', '`id`', 'mysql'));
    }

    public function testATransactionNeverUpgradesARowItHoldsShared(): void
    {
        $f = new SisFixture();
        $term = $f->term->value;
        $refused = $f->transactions->run(static function () use ($f, $term): bool {
            $f->sql->share('sis_terms', $term, 'id');
            $f->sql->share('sis_terms', $term, 'id');
            self::assertSame($term, $f->sql->currentShared('sis_terms', $term)['id']);
            try {
                $f->sql->lock('sis_terms', $term, 'id');
            } catch (LogicException) {
                try {
                    $f->sql->current('sis_terms', $term);
                } catch (LogicException) {
                    return true;
                }
            }
            return false;
        });
        self::assertTrue($refused, 'A shared term lock was upgraded in the same transaction.');
        // An exclusive lock taken first covers later shared reads and a repeated exclusive lock.
        $f->transactions->run(static function () use ($f, $term): void {
            $f->sql->lock('sis_terms', $term, 'id');
            $f->sql->share('sis_terms', $term, 'id');
            self::assertSame($term, $f->sql->currentShared('sis_terms', $term)['id']);
            $f->sql->lock('sis_terms', $term, 'id');
        });
        // Each transaction starts without the previous one's locks.
        $f->transactions->run(static fn () => $f->sql->lock('sis_terms', $term, 'id'));
        self::assertNull($f->transactions->run(static fn () => $f->sql->currentShared('sis_terms', 'missing')));
    }

    public function testReadersShareATermRowWhileItsWriterWaitsForThem(): void
    {
        $r = new WorkflowRecoveryFixture();
        $other = null;
        try {
            $f = $r->sis;
            if ($f->sql->driver() === 'sqlite') {
                self::markTestSkipped('SQLite serializes writers at the database; run with native qualification.');
            }
            require_once dirname(__DIR__) . '/Support/NativeQualificationDatabase.php';
            $other = NativeQualificationDatabase::workerConnection($r->workerFrame(1)['native']);
            $second = new SqlRecords($other->queryBuilder());
            $first = $f->connection->pdo;
            $this->shortLockWait($first, $f->sql->driver());
            $this->shortLockWait($other->pdo, $f->sql->driver());
            $term = $f->term->value;
            if ($f->sql->driver() === 'mysql') {
                // Application connections read committed data; REPEATABLE READ gap locks deadlock concurrent appends.
                foreach ([$first, $other->pdo] as $pdo) {
                    self::assertSame(
                        'READ-COMMITTED',
                        $pdo->query('SELECT @@SESSION.transaction_isolation')->fetchColumn(),
                    );
                }
            }

            $first->beginTransaction();
            $f->sql->share('sis_terms', $term, 'id');
            $other->pdo->beginTransaction();
            $started = microtime(true);
            $second->share('sis_terms', $term, 'id');
            self::assertNotNull($second->currentShared('sis_terms', $term));
            self::assertLessThan(0.9, microtime(true) - $started, 'A second reader waited for the first.');
            $other->pdo->rollBack();
            $other->pdo->beginTransaction();
            $this->assertLockWaitEnds(static fn () => $second->lock('sis_terms', $term, 'id'));
            $other->pdo->rollBack();
            $first->rollBack();

            // A writer that holds the row first keeps every reader waiting until it commits.
            $other->pdo->beginTransaction();
            $second->lock('sis_terms', $term, 'id');
            $first->beginTransaction();
            $this->assertLockWaitEnds(static fn () => $f->sql->share('sis_terms', $term, 'id'));
            $first->rollBack();
            $other->pdo->commit();
            $first->beginTransaction();
            $f->sql->share('sis_terms', $term, 'id');
            $first->commit();
        } finally {
            if ($other !== null && $other->pdo->inTransaction()) {
                $other->pdo->rollBack();
            }
            $other = null;
            if (isset($f) && $f->connection->pdo->inTransaction()) {
                $f->connection->pdo->rollBack();
            }
            $r->close();
        }
    }

    /**
     * The guarantee the in-transaction policy tests used to simulate: a registration, waitlist decision, drop or
     * withdrawal never commits against a registration window, offering, drop policy or graduate policy that changed
     * during its decision. Each decision holds the rows below shared; every publisher, on its own connection, waits
     * for it, and the next decision reads the publisher's committed change.
     */
    public function testEveryPolicyPublisherWaitsForADecisionInProgressAndTheNextDecisionSeesItsChange(): void
    {
        $r = new WorkflowRecoveryFixture();
        $other = null;
        try {
            $f = $r->sis;
            if ($f->sql->driver() === 'sqlite') {
                self::markTestSkipped('SQLite serializes writers at the database; run with native qualification.');
            }
            require_once dirname(__DIR__) . '/Support/NativeQualificationDatabase.php';
            $other = NativeQualificationDatabase::workerConnection($r->workerFrame(1)['native']);
            $second = new SqlRecords($other->queryBuilder());
            $first = $f->connection->pdo;
            $this->shortLockWait($first, $f->sql->driver());
            $this->shortLockWait($other->pdo, $f->sql->driver());
            $term = $f->term;
            $grades = $f->gradeCatalog();
            $graduate = new SqlGraduateRegistrationPolicyState($f->sql);
            $publisherGraduate = new SqlGraduateRegistrationPolicyState($second);
            $publishers = [
                'registration window' => static fn () => new SqlRegistrationWindowRepository($second)->lock($term),
                'drop policy' => static fn () => new SqlDropPolicyRepository($second, $grades)->lockTerm($term),
                'offering amendment' => static fn () => new SqlCatalogRevisionRepository($second)->lock('terms', $term),
                'role and access' => static fn () => new SqlAccessRepository($second)->lock(),
                'graduate policy' => static fn () => $publisherGraduate->current(),
            ];

            // The shared locks a registration, waitlist decision and drop take before deciding.
            $first->beginTransaction();
            new SqlRegistrationWindowRepository($f->sql)->share($term);
            new SqlDropPolicyRepository($f->sql, $grades)->shareTerm($term);
            new SqlAccessRepository($f->sql)->share();
            $version = $graduate->shared();
            foreach ($publishers as $name => $publish) {
                $other->pdo->beginTransaction();
                try {
                    $this->assertLockWaitEnds($publish, $name);
                } finally {
                    $other->pdo->rollBack();
                }
            }
            $first->commit();

            // A publication holds every row until it commits; the next decision waits, then reads the new version.
            $other->pdo->beginTransaction();
            foreach ($publishers as $publish) {
                $publish();
            }
            $second->update(
                'sis_graduate_registration_policy_state',
                ['version' => $version + 1],
                ['id' => GraduateRegistrationPolicy::ID],
            );
            $first->beginTransaction();
            $this->assertLockWaitEnds(static fn () => $graduate->shared(), 'next decision');
            $first->rollBack();
            $other->pdo->commit();
            $first->beginTransaction();
            new SqlDropPolicyRepository($f->sql, $grades)->shareTerm($term);
            self::assertSame($version + 1, $graduate->shared());
            $first->commit();
        } finally {
            if ($other !== null && $other->pdo->inTransaction()) {
                $other->pdo->rollBack();
            }
            $other = null;
            if (isset($f) && $f->connection->pdo->inTransaction()) {
                $f->connection->pdo->rollBack();
            }
            $r->close();
        }
    }

    private function shortLockWait(PDO $pdo, string $driver): void
    {
        $pdo->exec($driver === 'pgsql' ? "SET lock_timeout = '1s'" : 'SET SESSION innodb_lock_wait_timeout = 1');
    }

    private function assertLockWaitEnds(callable $attempt, string $name = 'row'): void
    {
        $started = microtime(true);
        try {
            $attempt();
            self::fail('The conflicting lock was granted while the other transaction held the ' . $name . '.');
        } catch (PDOException $error) {
            // PostgreSQL lock_not_available; MariaDB and MySQL lock wait timeout.
            self::assertTrue(
                ($error->errorInfo[0] ?? null) === '55P03' || (int) ($error->errorInfo[1] ?? 0) === 1205,
                'Expected a lock wait timeout, got SQLSTATE ' . ($error->errorInfo[0] ?? 'unknown') . '.',
            );
        }
        self::assertGreaterThanOrEqual(0.8, microtime(true) - $started);
    }
}
