<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Gradebook\Assignment;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Backup\BackupService;
use Domain\Shared\EventSourcing\HistoryAnchorService;
use Infrastructure\Backup\LazyBackupHistory;
use Infrastructure\Backup\NativeDatabaseSource;
use Infrastructure\Backup\PrivateBackupPaths;
use Infrastructure\Backup\ResticBackupEngine;
use Infrastructure\Backup\ResticProcess;
use Infrastructure\EventSourcing\HistoricalSchemaRegistry;
use Infrastructure\EventSourcing\SqlHistoricalEventStore;
use Infrastructure\EventSourcing\SqlHistoricalIntegrityVerifier;
use Infrastructure\EventSourcing\SqlHistoryInventory;
use Infrastructure\Operations\LocalGradebookCheckpoint;
use Infrastructure\Persistence\DatabaseUnitOfWork;
use Infrastructure\Persistence\SqlRecords;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Support\BackupFixture;
use Tests\Support\FictionalStudentBackupRecords;
use Tests\Support\NativeQualificationDatabase;

final class EncryptedBackupNativeTest extends TestCase
{
    public function testPostgresBackupRestoresFictionalBusinessTablesAndItsIndependentJournalCheckpoint(): void
    {
        if (
            getenv("ETSIS_WORKFLOW_NATIVE_QUALIFICATION") !== "1" ||
            !extension_loaded("pdo_pgsql") ||
            !is_executable((string) getenv("ETSIS_TEST_RESTIC"))
        ) {
            self::markTestSkipped(
                "Native encrypted backup qualification requires explicit private fixture settings.",
            );
        }
        require_once dirname(__DIR__) . "/Support/BackupFixture.php";
        require_once dirname(__DIR__) . '/Support/FictionalStudentBackupRecords.php';
        require_once dirname(__DIR__) .
        "/Support/NativeQualificationDatabase.php";
        $f = new BackupFixture(getenv("ETSIS_TEST_RESTIC"));
        $source = $target = null;
        try {
            mkdir($f->root . "/native-source", 0700);
            mkdir($f->root . "/native-target", 0700);
            $source = new NativeQualificationDatabase(
                $f->root . "/native-source",
            );
            $sis = $f->history->sis;
            [$student, $section, $assignment, $attempt] = $this->recordTwoAttempts($sis);
            $source->seed($sis);
            $sourceConnection = $source->connection();
            $this->addUnassignedMarks($sourceConnection->pdo, $student, $section, $assignment);
            $actor = $sis->access->actor;
            $verifyStudentWorkflows = FictionalStudentBackupRecords::record(
                FictionalStudentBackupRecords::open($sourceConnection, $f->project, $actor)
            );
            $settings = $source->workerSettings();
            $sql = new SqlRecords($sourceConnection->queryBuilder());
            $schemas = new HistoricalSchemaRegistry();
            $store = new SqlHistoricalEventStore(
                $sql,
                new DatabaseUnitOfWork($sourceConnection->queryBuilder()),
                $f->history->sis->clock,
                $f->history->codec,
                $schemas,
            );
            $anchorService = new HistoryAnchorService(
                new SqlHistoryInventory($sql),
                new SqlHistoricalIntegrityVerifier(
                    $sql,
                    $store,
                    $f->history->codec,
                    $schemas,
                ),
                $f->history->sis->clock,
            );
            $binary = realpath(
                getenv("ETSIS_TEST_PG_DUMP") ?: "/usr/bin/pg_dump",
            );
            $engine = new ResticBackupEngine(
                $f->config,
                new ResticProcess($f->config),
                new NativeDatabaseSource($settings, ["pgsql" => $binary]),
                new PrivateBackupPaths($f->project . "/public"),
            );
            $service = new BackupService(
                $engine,
                $f->files,
                new LazyBackupHistory(
                    static fn() => $anchorService,
                    $f->storage,
                ),
                $f->maintenance,
            );
            $before = $this->facts($sourceConnection->pdo);
            foreach (['sis_scores', 'sis_attendance'] as $table) {
                self::assertSame(2, $before[$table]['count']);
                self::assertSame($table === 'sis_attendance' ? 3 : 1, $before[$table . '_unassigned']['count']);
            }
            $marks = new LocalGradebookCheckpoint(
                \EventStoreFixture::config($f->history->sis->connection->queryBuilder()),
                $f->project . '/public',
                static fn() => $sql,
            );
            $options = [$f->root . '/checkpoints/marks', $f->root . '/operator/checkpoint.key', 'fictional-campus', 20];
            $marks->capture(...$options);
            self::assertTrue($marks->matches(...$options));
            $engine->initialize($f->config->budget());
            $captured = $service->capture(
                $f->config->plan,
                $f->config->budget(),
                true,
            );
            // A genuine later journal write on the fictional source must not be silently lost on promotion.
            $sameCutoff = $anchorService->capture("fictional-campus");
            // A changed working mark alone is invisible to a journal checkpoint.
            $change = $sourceConnection->pdo->prepare(
                'UPDATE sis_scores SET earned_hundredths = 8100, version = version + 1 WHERE enrollment_id = ?',
            );
            $change->execute([$attempt]);
            self::assertSame(1, $change->rowCount());
            self::assertTrue($anchorService->compare($sameCutoff, 'fictional-campus'));
            self::assertFalse($marks->matches(...$options));
            $working = $this->facts($sourceConnection->pdo);
            self::assertNotSame($before['sis_scores'], $working['sis_scores']);
            $working['sis_scores'] = $before['sis_scores'];
            self::assertSame($before, $working);
            $f->history->stream(1, $store);
            $laterCutoff = $anchorService->capture("fictional-campus");
            $laterSource = $this->facts($sourceConnection->pdo);
            self::assertNotSame($before, $laterSource);
            $manifest = $engine->read(
                $captured["snapshot"],
                $f->config->budget(),
            );
            self::assertSame("pgsql", $manifest->data["driver"]);
            $destination = $f->root . "/recovery";
            self::assertSame(
                "restored",
                $service->restore(
                    $captured["snapshot"],
                    $destination,
                    "fictional-campus",
                    $f->config->budget(),
                )["status"],
            );
            $target = new NativeQualificationDatabase(
                $f->root . "/native-target",
            );
            $targetSettings = $target->workerSettings();
            $native = new NativeDatabaseSource($targetSettings, [
                "pgsql" => $binary,
            ]);
            $environment = $native->export()["environment"];
            $environment["PGOPTIONS"] =
            "-c statement_timeout=10000 -c lock_timeout=1500";
            $restore = dirname($binary) . "/pg_restore";
            $listing = new Process(
                [$restore, "--list", $destination . "/database.dump"],
                timeout: 5,
            );
            $listing->run();
            self::assertSame(0, $listing->getExitCode());
            // Both disposable databases retain their own cleanup guards; these are test support, never SIS facts.
            $toc = array_filter(
                explode("\n", $listing->getOutput()),
                static fn(string $line): bool => !str_contains(
                    $line,
                    "etsis_qualification_owner",
                ),
            );
            $listPath = $f->root . "/restore.toc";
            file_put_contents($listPath, implode("\n", $toc));
            chmod($listPath, 0600);
            $process = new Process(
                [
                    $restore,
                    "--no-owner",
                    "--no-privileges",
                    "--exit-on-error",
                    "--single-transaction",
                    "--use-list=" . $listPath,
                    "--dbname=" . $environment["PGDATABASE"],
                    $destination . "/database.dump",
                ],
                env: $environment,
                timeout: 15,
            );
            $process->disableOutput();
            $process->run();
            self::assertSame(
                0,
                $process->getExitCode(),
                "Fictional PostgreSQL restore did not complete.",
            );
            self::assertSame($before, $this->facts($target->connection()->pdo));
            self::assertSame($laterSource, $this->facts($sourceConnection->pdo));
            $recovered = FictionalStudentBackupRecords::open(
                $target->connection(),
                $destination . '/files' . $f->project,
                $actor
            );
            $target->connection()->pdo->beginTransaction();
            try {
                $verifyStudentWorkflows($recovered);
            } finally {
                $target->connection()->pdo->rollBack();
            }
            self::assertSame($before, $this->facts($target->connection()->pdo));
            $restoredSql = new SqlRecords(
                $target->connection()->queryBuilder(),
            );
            $recoveredKeys = json_decode(
                file_get_contents(
                    $destination . "/files" . $f->project . "/event-keys.json",
                ),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            $recoveredConfiguration = \Qubus\Config\Collection::factory([]);
            $recoveredConfiguration->setConfigKey("event_history", [
                "active_key_id" => "v1",
                "keys" => $recoveredKeys,
            ]);
            $recoveredCodec = new \Infrastructure\EventSourcing\ProtectedEventCodec(
                $recoveredConfiguration,
            );
            $restoredStore = new SqlHistoricalEventStore(
                $restoredSql,
                new DatabaseUnitOfWork($target->connection()->queryBuilder()),
                $f->history->sis->clock,
                $recoveredCodec,
                $schemas,
            );
            $verifier = new HistoryAnchorService(
                new SqlHistoryInventory($restoredSql),
                new SqlHistoricalIntegrityVerifier(
                    $restoredSql,
                    $restoredStore,
                    $recoveredCodec,
                    $schemas,
                ),
                $f->history->sis->clock,
            );
            $anchor = $f->storage->read(
                $f->root . "/checkpoints/" . $captured["bundle"] . ".anchor",
                $f->config->plan->checkpointKey,
            );
            self::assertTrue($verifier->compare($anchor, "fictional-campus"));
            self::assertGreaterThan(3, $before['sis_history_events']['count']);
            self::assertSame($before['sis_history_events']['count'], $anchor->data['inventory']['events']);
            self::assertFalse($anchorService->compare($anchor, "fictional-campus"));
            $target->connection()->pdo->exec("SET default_transaction_read_only = on");
            $restoredMarks = new LocalGradebookCheckpoint(
                $recoveredConfiguration,
                $f->project . '/public',
                static fn() => $restoredSql,
            );
            self::assertTrue($restoredMarks->matches(...$options));
            self::assertSame(
                "both_checkpoints_match",
                $verifier->compareCutover($anchor, $sameCutoff, "fictional-campus", 2000),
            );
            self::assertSame(
                "cutover_mismatch",
                $verifier->compareCutover($anchor, $laterCutoff, "fictional-campus", 2000),
            );
            self::assertSame(
                "cutover_checkpoint_matches",
                $anchorService->compareCutover($anchor, $laterCutoff, "fictional-campus", 2000),
            );
            self::assertSame($before, $this->facts($target->connection()->pdo));
            self::assertSame($laterSource, $this->facts($sourceConnection->pdo));
        } finally {
            $target?->close();
            $source?->close();
            $f->dispose();
        }
    }

    private function recordTwoAttempts(\SisFixture $sis): array
    {
        $student = $sis->student($sis->user())->id;
        $section = $sis->section(faculty: $sis->access->actor)->id;
        $sis->service->register($student, $section, true);
        $book = $sis->gradebook();
        $day = new DateTimeImmutable('2026-08-11');
        $assignment = EntityId::generate();
        $book->addAssignment(new Assignment($assignment, $section, 'Fictional quiz', 10000, $day));
        $book->score($assignment, $student, 9200, 0);
        $book->attendance($student, $section, $day, 'late');
        $drop = $sis->drops->review($student, $section);
        $sis->drops->commit(
            $student,
            $section,
            new EntityId($drop['enrollment_id']),
            $drop['version'],
            new EntityId($drop['operation_id']),
            $drop['revision'],
            $drop['effective_on'],
        );
        $next = $sis->service->register($student, $section, true);
        $book->score($assignment, $student, 7800, 0);
        $book->attendance($student, $section, $day, 'present');
        return [$student->value, $section->value, $assignment->value, $next->id->value];
    }

    private function addUnassignedMarks(\PDO $pdo, string $student, string $section, string $assignment): void
    {
        // The disposable clone starts with the current schema. Model separately retained pre-upgrade rows.
        $pdo->exec('CREATE TABLE sis_scores_unassigned AS SELECT id, assignment_id, student_id, '
            . 'earned_hundredths, version, excused FROM sis_scores WITH NO DATA');
        $pdo->exec('CREATE TABLE sis_attendance_unassigned AS SELECT id, section_id, student_id, '
            . 'held_on, status, version FROM sis_attendance WITH NO DATA');
        $pdo->prepare('INSERT INTO sis_scores_unassigned VALUES (?, ?, ?, 0, 2, 1)')
            ->execute([EntityId::generate()->value, $assignment, $student]);
        $pdo->prepare('INSERT INTO sis_attendance_unassigned VALUES (?, ?, ?, ?, ?, 2)')
            ->execute([EntityId::generate()->value, $section, $student, '2026-08-11', 'absent']);
    }

    private function facts(\PDO $pdo): array
    {
        $tables = $pdo
            ->query(
                "SELECT tablename FROM pg_tables WHERE schemaname = current_schema() "
                . "AND tablename <> 'etsis_qualification_owner' ORDER BY tablename",
            )
            ->fetchAll(\PDO::FETCH_COLUMN);
        $facts = [];
        foreach ($tables as $table) {
            $q = '"' . str_replace('"', '""', $table) . '"';
            $rows = $pdo
                ->query("SELECT row_to_json(t)::text FROM " . $q . " t")
                ->fetchAll(\PDO::FETCH_COLUMN);
            sort($rows, SORT_STRING);
            $facts[$table] = [
                "count" => count($rows),
                "sha256" => hash("sha256", implode("\n", $rows)),
            ];
        }
        return $facts;
    }
}
