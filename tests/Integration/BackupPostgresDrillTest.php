<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Backup\BackupService;
use Domain\Shared\EventSourcing\HistoryAnchorService;
use Infrastructure\Backup\BackupConfiguration;
use Infrastructure\Backup\LazyBackupHistory;
use Infrastructure\Backup\NativeDatabaseSource;
use Infrastructure\Backup\PrivateBackupPaths;
use Infrastructure\Backup\ResticBackupEngine;
use Infrastructure\Backup\ResticProcess;
use Infrastructure\Backup\RestoreDrill;
use Infrastructure\EventSourcing\HistoricalSchemaRegistry;
use Infrastructure\EventSourcing\SqlHistoricalEventStore;
use Infrastructure\EventSourcing\SqlHistoricalIntegrityVerifier;
use Infrastructure\EventSourcing\SqlHistoryInventory;
use Infrastructure\Persistence\DatabaseUnitOfWork;
use Infrastructure\Persistence\SqlRecords;
use PHPUnit\Framework\TestCase;
use Tests\Support\BackupFixture;
use Tests\Support\NativeQualificationDatabase;

/**
 * Opt-in PostgreSQL restore drill with fictional records in two owned disposable databases: the drill imports a
 * real encrypted bundle into an empty database, checks the journal with the recovered keys only, and refuses a
 * non-empty database and the source database. Requires ETSIS_WORKFLOW_NATIVE_QUALIFICATION=1, the private
 * ETSIS_QUALIFICATION_CONTROL_FILE, ETSIS_TEST_RESTIC and PostgreSQL client tools; see
 * native-workflow-qualification.md.
 */
final class BackupPostgresDrillTest extends TestCase
{
    public function testDrillRestoresIntoAnEmptyDisposablePostgresDatabaseAndChecksTheJournalWithRecoveredKeys(): void
    {
        if (
            getenv("ETSIS_WORKFLOW_NATIVE_QUALIFICATION") !== "1" ||
            !extension_loaded("pdo_pgsql") ||
            !is_executable((string) getenv("ETSIS_TEST_RESTIC"))
        ) {
            self::markTestSkipped("The PostgreSQL restore drill requires explicit private native fixture settings.");
        }
        require_once dirname(__DIR__) . "/Support/BackupFixture.php";
        require_once dirname(__DIR__) . "/Support/NativeQualificationDatabase.php";
        $dump = realpath(getenv("ETSIS_TEST_PG_DUMP") ?: "/usr/bin/pg_dump");
        $client = realpath(getenv("ETSIS_TEST_PG_RESTORE") ?: dirname((string) $dump) . "/pg_restore");
        self::assertIsString($client);
        $f = new BackupFixture((string) getenv("ETSIS_TEST_RESTIC"));
        $source = $target = null;
        try {
            mkdir($f->root . "/native-source", 0700);
            mkdir($f->root . "/native-target", 0700);
            $source = new NativeQualificationDatabase($f->root . "/native-source");
            $source->seed($f->history->sis);
            $live = $source->workerSettings();
            $connection = $source->connection();
            $sql = new SqlRecords($connection->queryBuilder());
            $schemas = new HistoricalSchemaRegistry();
            $store = new SqlHistoricalEventStore(
                $sql,
                new DatabaseUnitOfWork($connection->queryBuilder()),
                $f->history->sis->clock,
                $f->history->codec,
                $schemas,
            );
            $f->history->stream(1, $store);
            $anchors = new HistoryAnchorService(
                new SqlHistoryInventory($sql),
                new SqlHistoricalIntegrityVerifier($sql, $store, $f->history->codec, $schemas),
                $f->history->sis->clock,
            );
            $target = new NativeQualificationDatabase($f->root . "/native-target");
            $drillSettings = $target->workerSettings();
            $target->unmarkForEmptyRestore();
            $password = $f->root . "/operator/drill.password";
            file_put_contents($password, $drillSettings["password"]);
            chmod($password, 0600);
            $f->settings["tools"]["pgsql"] = $dump;
            $f->settings["drill"] = [
                "client" => $client,
                "dsn" => $drillSettings["dsn"],
                "username" => $drillSettings["username"],
                "password_file" => $password,
            ];
            $f->saveSettings();
            $config = BackupConfiguration::load(
                $f->configurationFile,
                $f->project,
                $f->project . "/event-keys.json",
                true,
            );
            $paths = new PrivateBackupPaths($f->project . "/public");
            $engine = new ResticBackupEngine(
                $config,
                new ResticProcess($config),
                new NativeDatabaseSource($live, $config->tools),
                $paths,
            );
            $service = new BackupService(
                $engine,
                $f->files,
                new LazyBackupHistory(static fn() => $anchors, $f->storage),
                $f->maintenance,
            );
            $budget = $config->budget();
            $engine->initialize($budget);
            $bundle = $service->capture($config->plan, $budget, true);
            self::assertSame("pgsql", $engine->read($bundle["snapshot"], $budget)->data["driver"]);
            $events = static fn(\PDO $pdo): int =>
                (int) $pdo->query("SELECT COUNT(*) FROM sis_history_events")->fetchColumn();
            $sourceEvents = $events($connection->pdo);
            self::assertGreaterThan(0, $sourceEvents);
            $drill = new RestoreDrill(
                $service,
                $engine,
                $config,
                $paths,
                ["dsn" => $live["dsn"]],
                $f->project,
                $f->project . "/event-keys.json",
                $f->storage,
            );
            mkdir($f->root . "/drills", 0700);
            $result = $drill->drill($bundle["snapshot"], $f->root . "/drills/first", $budget);
            self::assertSame("drill_passed", $result["status"]);
            self::assertSame(
                ["bundle_verified" => "passed", "database_imported" => "passed", "journal_checkpoint" => "passed"],
                $result["checks"],
            );
            self::assertSame([false, false], [$result["database_changed"], $result["activated"]]);
            self::assertGreaterThan(0, $result["rows"]);
            $restored = new \PDO(
                $drillSettings["dsn"],
                $drillSettings["username"],
                $drillSettings["password"],
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION],
            );
            self::assertSame($sourceEvents, $events($restored));
            self::assertSame($sourceEvents, $events($connection->pdo), "The source database changed.");
            $report = $f->root . "/drills/first/drill-report.json";
            self::assertSame(0, fileperms($report) & 0077);
            self::assertStringNotContainsString($drillSettings["password"], file_get_contents($report));
            $restored = null;
            try {
                $drill->drill($bundle["snapshot"], $f->root . "/drills/second", $budget);
                self::fail("A non-empty drill database was accepted.");
            } catch (\RuntimeException $error) {
                self::assertStringContainsString("empty disposable database", $error->getMessage());
            }
            $f->settings["drill"]["dsn"] = $live["dsn"];
            $f->saveSettings();
            $sameAsLive = BackupConfiguration::load(
                $f->configurationFile,
                $f->project,
                $f->project . "/event-keys.json",
                true,
            );
            try {
                new RestoreDrill(
                    $service,
                    $engine,
                    $sameAsLive,
                    $paths,
                    ["dsn" => $live["dsn"]],
                    $f->project,
                    $f->project . "/event-keys.json",
                    $f->storage,
                )->drill($bundle["snapshot"], $f->root . "/drills/live", $budget);
                self::fail("The source database was accepted as a drill target.");
            } catch (\RuntimeException $error) {
                self::assertStringContainsString("live application database", $error->getMessage());
            }
            self::assertSame($sourceEvents, $events($connection->pdo), "The source database changed.");
        } finally {
            $target?->close();
            $source?->close();
            $f->dispose();
        }
    }
}
