<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Backup\BackupService;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Operations\MaintenanceState;
use Infrastructure\Backup\BackupPasswordRotation;
use Infrastructure\Backup\LazyBackupHistory;
use Infrastructure\Backup\NativeDatabaseSource;
use Infrastructure\Backup\PrivateBackupPaths;
use Infrastructure\Backup\ResticBackupEngine;
use Infrastructure\Backup\ResticProcess;
use Infrastructure\Backup\RestoreDrill;
use Infrastructure\EventSourcing\HistoricalSchemaRegistry;
use Infrastructure\EventSourcing\SqlHistoricalEventStore;
use Infrastructure\Persistence\DatabaseUnitOfWork;
use Infrastructure\Persistence\SqlRecords;
use PHPUnit\Framework\TestCase;
use Tests\Support\BackupFixture;

/** Real local Restic with fictional records: password rotation, the isolated drill, cutover and rollback checks. */
final class BackupDrillTest extends TestCase
{
    private BackupFixture $fixture;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . "/Support/BackupFixture.php";
        $binary = getenv("ETSIS_TEST_RESTIC");
        if (!is_string($binary) || !is_executable($binary)) {
            self::markTestSkipped("Set ETSIS_TEST_RESTIC to an explicitly installed test Restic executable.");
        }
        $this->fixture = new BackupFixture($binary);
        $this->fixture->engine->initialize($this->fixture->config->budget());
    }

    protected function tearDown(): void
    {
        if (isset($this->fixture)) {
            $this->fixture->dispose();
        }
    }

    private function paths(): PrivateBackupPaths
    {
        return new PrivateBackupPaths($this->fixture->project . "/public");
    }

    private function engineFor(\Infrastructure\Backup\BackupConfiguration $config): ResticBackupEngine
    {
        return new ResticBackupEngine(
            $config,
            new ResticProcess($config),
            new NativeDatabaseSource(["dsn" => "sqlite:/nonexistent.sqlite"], []),
            $this->paths(),
        );
    }

    private function drill(): RestoreDrill
    {
        $f = $this->fixture;
        return new RestoreDrill(
            $f->service,
            $f->engine,
            $f->config,
            $this->paths(),
            ["dsn" => "sqlite:" . $f->root . "/source.sqlite"],
            $f->project,
            $f->project . "/event-keys.json",
            $f->storage,
        );
    }

    private function password(string $name, string $text): string
    {
        $path = $this->fixture->root . "/operator/" . $name;
        file_put_contents($path, $text);
        chmod($path, 0600);
        return $path;
    }

    public function testRotationAddsAndVerifiesTheNewKeyBeforeRemovingTheOldOne(): void
    {
        $f = $this->fixture;
        $budget = $f->config->budget();
        $bundle = $f->service->capture($f->config->plan, $budget, true);
        $rotation = new BackupPasswordRotation($f->config, $f->files, $this->paths());
        try {
            $rotation->rotate($f->config->passwordFile, "Fictional rotation.", $budget);
            self::fail("The current password file was accepted as its own replacement.");
        } catch (\RuntimeException) {
            self::assertCount(1, $f->engine->recent($budget), "A refused rotation must leave the old key working.");
        }
        try {
            $rotation->rotate(
                $this->password("short", "too-short"),
                "Fictional rotation.",
                $budget,
            );
            self::fail("A short password was accepted.");
        } catch (\RuntimeException) {
            self::assertCount(1, $f->engine->recent($budget));
        }
        $new = $this->password("restic.next", "fictional-rotated-restic-password-" . bin2hex(random_bytes(16)));
        $result = $rotation->rotate($new, "Fictional scheduled rotation.", $budget);
        self::assertSame("rotated", $result["status"]);
        self::assertNotSame($result["added_key"], $result["removed_key"]);
        self::assertStringNotContainsString("fictional-rotated", json_encode($result));
        $rotated = $f->config->withPasswordFile($new);
        self::assertSame(
            [$bundle["snapshot"]],
            array_column($this->engineFor($rotated)->recent($budget), "snapshot"),
        );
        $keys = json_decode(new ResticProcess($rotated)->run(["key", "list"], $budget), true);
        self::assertSame([$result["added_key"]], array_column($keys, "id"));
        $records = array_filter(
            $this->engineFor($rotated)->catalog($budget),
            static fn(array $s): bool => in_array("part:rotation", $s["tags"], true),
        );
        self::assertCount(1, $records);
        self::assertSame(
            "Fictional scheduled rotation.",
            $this->engineFor($rotated)->readRecord(array_values($records)[0]["id"], $budget)["reason"],
        );
        $this->expectException(\RuntimeException::class);
        $f->engine->recent($budget);
    }

    public function testDrillImportsIntoADisposableDatabaseAndChecksTheJournalWithRecoveredKeysOnly(): void
    {
        $f = $this->fixture;
        $budget = $f->config->budget();
        $bundle = $f->service->capture($f->config->plan, $budget, true);
        $source = hash_file("sha256", $f->root . "/source.sqlite");
        mkdir($f->root . "/drills", 0700);
        $result = $this->drill()->drill($bundle["snapshot"], $f->root . "/drills/first", $budget);
        self::assertSame("drill_passed", $result["status"]);
        self::assertSame(
            ["bundle_verified" => "passed", "database_imported" => "passed", "journal_checkpoint" => "passed"],
            $result["checks"],
        );
        self::assertGreaterThan(0, $result["rows"]);
        self::assertSame([false, false], [$result["database_changed"], $result["activated"]]);
        self::assertSame($source, hash_file("sha256", $f->root . "/source.sqlite"), "The live database changed.");
        $report = $f->root . "/drills/first/drill-report.json";
        self::assertSame(0, fileperms($report) & 0077);
        self::assertStringNotContainsString($f->root, file_get_contents($report) . json_encode($result));
        $drilled = new \PDO("sqlite:" . $f->root . "/drills/first/drill.sqlite");
        $live = new \PDO("sqlite:" . $f->root . "/source.sqlite");
        $count = static fn(\PDO $pdo): int => (int) $pdo->query("SELECT COUNT(*) FROM sis_queue_jobs")->fetchColumn();
        if (in_array("sis_queue_jobs", $f->connection->listTables(), true)) {
            self::assertSame($count($live), $count($drilled), "The drill must not create or consume queued work.");
        }
        // A wrong checkpoint key or a missing keyring is a failed journal check, never a pass.
        file_put_contents($f->project . "/event-keys.json", json_encode(["v9" => "not-a-key"]));
        $second = $f->service->capture($f->config->plan, $budget, true);
        $failed = $this->drill()->drill($second["snapshot"], $f->root . "/drills/second", $budget);
        self::assertSame("drill_failed", $failed["status"]);
        self::assertSame("failed", $failed["checks"]["journal_checkpoint"]);
    }

    public function testCutoverNeedsAQuiescedBundleMatchingTheDrainedSourceWhileTheOlderBundleStaysARollbackPoint(): void
    {
        $f = $this->fixture;
        $budget = $f->config->budget();
        mkdir($f->root . "/drills", 0700);
        $open = new class implements MaintenanceMode {
            public function status(): MaintenanceState
            {
                return MaintenanceState::up();
            }
            public function down(int $retryAfter = 300, ?string $expectedRevision = null): MaintenanceState
            {
                return $this->status();
            }
            public function up(?string $expectedRevision = null): MaintenanceState
            {
                return $this->status();
            }
        };
        $online = new BackupService(
            $f->engine,
            $f->files,
            new LazyBackupHistory(fn() => $f->anchors, $f->storage),
            $open,
        )->captureOnline($f->config->plan, $budget);
        $cutover = $f->root . "/checkpoints/cutover.anchor";
        $f->storage->write($cutover, $f->config->plan->checkpointKey, $f->anchors->capture("fictional-campus", 2000));
        self::assertSame(
            "online_bundle_not_a_cutover_boundary",
            $this->drill()->drill($online["snapshot"], $f->root . "/drills/online", $budget, $cutover)["status"],
        );
        self::assertDirectoryDoesNotExist($f->root . "/drills/online");
        $before = $f->service->capture($f->config->plan, $budget, true);
        $ready = $this->drill()->drill($before["snapshot"], $f->root . "/drills/ready", $budget, $cutover);
        self::assertSame(["cutover_ready", "both_checkpoints_match"], [$ready["status"], $ready["cutover"]]);
        // A later protected decision on the drained source makes the older bundle a stale cutover candidate.
        $sql = new SqlRecords($f->connection->queryBuilder());
        $f->history->stream(2, new SqlHistoricalEventStore(
            $sql,
            new DatabaseUnitOfWork($f->connection->queryBuilder()),
            $f->history->sis->clock,
            $f->history->codec,
            new HistoricalSchemaRegistry(),
        ));
        $later = $f->root . "/checkpoints/later.anchor";
        $f->storage->write($later, $f->config->plan->checkpointKey, $f->anchors->capture("fictional-campus", 2000));
        $stale = $this->drill()->drill($before["snapshot"], $f->root . "/drills/stale", $budget, $later);
        self::assertSame(["cutover_refused", "cutover_mismatch"], [$stale["status"], $stale["cutover"]]);
        self::assertSame("passed", $stale["checks"]["journal_checkpoint"]);
        // The same pre-cutover bundle still restores as a rollback point against its own checkpoint.
        $rollback = $this->drill()->drill($before["snapshot"], $f->root . "/drills/rollback", $budget);
        self::assertSame("drill_passed", $rollback["status"]);
    }

    public function testTheDrillRefusesTheLiveDatabaseAndMysqlCredentialsStayInAPrivateOptionFile(): void
    {
        self::assertTrue(RestoreDrill::sameDatabase(
            "pgsql:host=DB.example.test;port=5432;dbname=campus",
            "pgsql:host=db.example.test;dbname=CAMPUS",
        ));
        self::assertFalse(RestoreDrill::sameDatabase(
            "pgsql:host=db.example.test;dbname=campus_drill",
            "pgsql:host=db.example.test;dbname=campus",
        ));
        self::assertTrue(RestoreDrill::sameDatabase("mysql:host=db;dbname=sis", "mysql:host=db;port=3306;dbname=sis"));
        $source = new NativeDatabaseSource(
            ["dsn" => "mysql:host=db;port=3306;dbname=fictional_sis", "username" => "app",
                "password" => 'fictional "quoted" \\ secret'],
            ["mysql" => realpath("/usr/bin/sqlite3")],
        );
        self::assertSame("mysql", $source->driver());
        $export = $source->export($this->fixture->root . "/work");
        self::assertStringNotContainsString("secret", implode(" ", $export["command"]) . json_encode($export["environment"]));
        self::assertStringStartsWith("--defaults-extra-file=" . $this->fixture->root . "/work/", $export["command"][1]);
        self::assertContains("--single-transaction", $export["command"]);
        self::assertSame("fictional_sis", end($export["command"]));
        self::assertStringContainsString('password="fictional \\"quoted\\" \\\\ secret"', $export["option_file"]["bytes"]);
        $this->expectException(\RuntimeException::class);
        new NativeDatabaseSource(["dsn" => "mysql:host=db;dbname=bad name"], ["mysql" => realpath("/usr/bin/sqlite3")])
            ->export($this->fixture->root . "/work");
    }
}
