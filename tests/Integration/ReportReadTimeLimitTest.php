<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Reporting\ValueObject\ReportQuery;
use Domain\Shared\Exception\ValidationException;
use Infrastructure\Reporting\SqlRelationalReportSource;
use Infrastructure\Reporting\SqlReportResultReader;
use PHPUnit\Framework\TestCase;
use Tests\Support\NativeQualificationDatabase;
use Tests\Support\WorkflowRecoveryFixture;

/**
 * A complete report read is bounded by its work limit even inside one statement: on PostgreSQL a statement that
 * waits or runs past the limit is stopped by the server and refused calmly, with nothing accepted or kept.
 */
final class ReportReadTimeLimitTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
    }

    public function testAStatementPastTheWorkLimitIsRefusedWithNoPartialResult(): void
    {
        $r = new WorkflowRecoveryFixture();
        $other = null;
        try {
            $f = $r->sis;
            if ($f->sql->driver() !== 'pgsql') {
                self::markTestSkipped('The per-statement work limit is enforced on PostgreSQL; run natively there.');
            }
            require_once dirname(__DIR__) . '/Support/NativeQualificationDatabase.php';
            $f->access->staff = true;
            $source = new SqlRelationalReportSource($f->sql);
            $reader = new SqlReportResultReader($f->connection->queryBuilder(), $source);
            $definition = ['dataset' => 'students', 'columns' => [
                ['field' => 'institutional_id', 'label' => 'ID', 'aggregate' => 'none'],
            ], 'joins' => [], 'filters' => null, 'having' => null, 'sort' => [], 'distinct' => false];
            $query = new ReportQuery($definition, $source->datasets()['students']);
            $session = $f->connection->pdo->query('SHOW statement_timeout')->fetchColumn();

            // Another session holds the dataset's table, so the first page waits inside one statement.
            $other = NativeQualificationDatabase::workerConnection($r->workerFrame(1)['native']);
            $other->pdo->beginTransaction();
            $other->pdo->exec('LOCK TABLE sis_students IN ACCESS EXCLUSIVE MODE');
            $accepted = 0;
            $started = microtime(true);
            try {
                $reader->read($query, static function (array $page) use (&$accepted): void {
                    $accepted += count($page);
                }, 25000, 16 * 1024 * 1024, 1);
                self::fail('A report read outlasted its work limit.');
            } catch (ValidationException $refused) {
                self::assertSame(
                    'This complete report reached its work limit. Narrow the report; no partial result was saved.',
                    $refused->errors[0]['message'],
                );
            }
            $elapsed = microtime(true) - $started;
            self::assertSame(0, $accepted);
            self::assertGreaterThan(0.9, $elapsed);
            self::assertLessThan(4.0, $elapsed, 'The work limit, not the session timeout, ended the wait.');
            self::assertFalse($f->connection->pdo->inTransaction());
            // The limit belonged to the read's own transaction; the session keeps its earlier setting.
            self::assertSame($session, $f->connection->pdo->query('SHOW statement_timeout')->fetchColumn());
            $other->pdo->rollBack();

            // Once the table is free, the same read completes.
            $reader->read($query, static function (array $page) use (&$accepted): void {
                $accepted += count($page);
            }, 25000, 16 * 1024 * 1024, 1);
            self::assertSame(count($f->sql->rows('sis_students', [])), $accepted);
        } finally {
            if ($other !== null && $other->pdo->inTransaction()) {
                $other->pdo->rollBack();
            }
            $other = null;
            $r->close();
        }
    }
}
