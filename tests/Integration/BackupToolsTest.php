<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Backup\BackupCatalog;
use Domain\Shared\Backup\BackupDispositions;
use Domain\Shared\Backup\BackupPausedException;
use Domain\Shared\Backup\BackupRetention;
use Domain\Shared\Backup\BackupService;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Operations\MaintenanceState;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Backup\LazyBackupHistory;
use Infrastructure\Backup\PrivateBackupPaths;
use Infrastructure\Backup\ResticBackupEngine;
use Infrastructure\Backup\ResticProcess;
use Infrastructure\Backup\NativeDatabaseSource;
use Infrastructure\Backup\RestoreDispositionCheck;
use PHPUnit\Framework\TestCase;
use Tests\Support\BackupFixture;

/** Real local Restic encryption with fictional records: online capture, holds, retention and the restore check. */
final class BackupToolsTest extends TestCase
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

    private function online(bool $open = true): BackupService
    {
        $f = $this->fixture;
        $maintenance = new class ($open) implements MaintenanceMode {
            public function __construct(private bool $open)
            {
            }
            public function status(): MaintenanceState
            {
                return $this->open
                ? MaintenanceState::up()
                : MaintenanceState::down(300, new \DateTimeImmutable("2026-12-30T00:00:00Z"));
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
        return new BackupService(
            $f->engine,
            $f->files,
            new LazyBackupHistory(fn() => $f->anchors, $f->storage),
            $maintenance,
        );
    }

    /** A second engine over the same repository: nothing carried in memory or the SIS database. */
    private function freshEngine(): ResticBackupEngine
    {
        $f = $this->fixture;
        return new ResticBackupEngine(
            $f->config,
            new ResticProcess($f->config),
            new NativeDatabaseSource(["dsn" => "sqlite:/nonexistent.sqlite"], []),
            new PrivateBackupPaths($f->project . "/public"),
        );
    }

    public function testOnlineCaptureWhileOpenProducesARestorableBundleMarkedOnlineAndSkipsDuringMaintenance(): void
    {
        $f = $this->fixture;
        $budget = $f->config->budget();
        $result = $this->online()->captureOnline($f->config->plan, $budget);
        self::assertSame(["captured", "online"], [$result["status"], $result["mode"]]);
        self::assertSame("online", $f->engine->read($result["snapshot"], $budget)->mode());
        $restored = $f->service->restore($result["snapshot"], $f->root . "/restore", "fictional-campus", $budget);
        self::assertSame("restored", $restored["status"]);
        self::assertFileExists($f->root . "/restore/verified.json");
        $quiesced = $f->service->capture($f->config->plan, $budget, true);
        self::assertSame("quiesced", $f->engine->read($quiesced["snapshot"], $budget)->mode());
        try {
            $this->online(false)->captureOnline($f->config->plan, $budget);
            self::fail("An online capture ran during maintenance.");
        } catch (BackupPausedException) {
            self::assertCount(2, $f->engine->recent($budget));
        }
    }

    public function testHoldsLiveInTheRepositoryAndRetentionRemovesOnlyWholeUnheldBundles(): void
    {
        $f = $this->fixture;
        $budget = $f->config->budget();
        $oldest = $f->service->capture($f->config->plan, $budget, true);
        $middle = $f->service->capture($f->config->plan, $budget, true);
        $newest = $f->service->capture($f->config->plan, $budget, true);
        $catalog = new BackupCatalog($f->engine, $f->files);
        self::assertSame("held", $catalog->hold($oldest["snapshot"], "Fictional litigation hold.", $budget)["status"]);
        $fresh = new BackupCatalog($this->freshEngine(), $f->files);
        self::assertSame(1, $fresh->status($budget)["holds"]);
        $policy = new BackupRetention(1, 0, 0);
        $now = new \DateTimeImmutable("now", new \DateTimeZone("UTC"));
        $preview = $fresh->retention($policy, false, null, $now, $budget);
        self::assertSame([$middle["bundle"]], array_column($preview["remove"], "bundle"));
        self::assertCount(3, $f->engine->recent($budget));
        $fresh->retention($policy, true, "Fictional nightly retention.", $now, $budget);
        $left = array_column($f->engine->recent($budget), "snapshot");
        self::assertEqualsCanonicalizing([$oldest["snapshot"], $newest["snapshot"]], $left);
        $ids = array_column($f->engine->catalog($budget), "id");
        foreach ($left as $snapshot) {
            $manifest = $f->engine->read($snapshot, $budget);
            self::assertContains($manifest->data["database"], $ids, "A kept bundle lost its database export.");
            self::assertContains($manifest->data["files"], $ids, "A kept bundle lost its files.");
        }
        foreach ($f->engine->catalog($budget) as $snapshot) {
            self::assertNotContains("bundle:" . $middle["bundle"], $snapshot["tags"], "A removed bundle left parts.");
        }
        self::assertCount(1, array_filter(
            $f->engine->catalog($budget),
            static fn(array $s): bool => in_array("part:retention", $s["tags"], true),
        ));
        self::assertSame("released", $fresh->release($oldest["snapshot"], "Fictional hold ended.", $budget)["status"]);
        $fresh->retention($policy, true, "Fictional retention after release.", $now, $budget);
        self::assertSame([$newest["snapshot"]], array_column($f->engine->recent($budget), "snapshot"));
        $status = $fresh->status($budget);
        self::assertSame([1, 0, "quiesced"], [
            $status["complete_bundles"],
            $status["holds"],
            $status["last_completed_mode"],
        ]);
        self::assertStringNotContainsString($f->root, json_encode($status));
    }

    public function testRestoreCheckRemovesDocumentsRemovedLiveAfterTheBackupFromTheIsolatedRestoreOnly(): void
    {
        $f = $this->fixture;
        $budget = $f->config->budget();
        $application = EntityId::generate()->value;
        $removed = EntityId::generate()->value;
        $kept = EntityId::generate()->value;
        $directory = $f->project . "/storage/app/admissions/documents/" . $application;
        mkdir($directory, 0700, true);
        foreach ([$removed . ".protected", $removed . ".protected.location", $kept . ".protected"] as $name) {
            file_put_contents($directory . "/" . $name, "Fictional encrypted document bytes.");
            chmod($directory . "/" . $name, 0600);
        }
        $result = $f->service->capture($f->config->plan, $budget, true);
        $destination = $f->root . "/restore";
        $f->service->restore($result["snapshot"], $destination, "fictional-campus", $budget);
        $student = EntityId::generate()->value;
        $dispositions = new class ($application, $removed, $student) implements BackupDispositions {
            public ?int $since = null;
            public function __construct(private string $application, private string $document, private string $student)
            {
            }
            public function removedDocuments(int $limit): array
            {
                return [["application" => $this->application, "document" => $this->document]];
            }
            public function advisingDisposedSince(int $since, int $limit): array
            {
                $this->since = $since;
                return [$this->student];
            }
        };
        $check = new RestoreDispositionCheck(
            $f->engine,
            $f->files,
            $dispositions,
            new PrivateBackupPaths($f->project . "/public"),
        );
        $restoredDirectory = $destination . "/files" . $directory;
        $preview = $check->check($destination, "fictional-campus", false, $budget);
        self::assertSame([1, 0, 1], [
            $preview["documents_found"],
            $preview["documents_removed"],
            $preview["advising_after_backup"],
        ]);
        self::assertFileExists($restoredDirectory . "/" . $removed . ".protected");
        $manifest = $f->engine->read($result["snapshot"], $budget);
        self::assertSame(strtotime($manifest->capturedAt()), $dispositions->since);
        $applied = $check->check($destination, "fictional-campus", true, $budget);
        self::assertSame(1, $applied["documents_removed"]);
        self::assertFileDoesNotExist($restoredDirectory . "/" . $removed . ".protected");
        self::assertFileDoesNotExist($restoredDirectory . "/" . $removed . ".protected.location");
        self::assertFileExists($restoredDirectory . "/" . $kept . ".protected");
        self::assertFileExists($directory . "/" . $removed . ".protected", "The live file must never be touched.");
        $reports = glob($destination . "/restore-check-*.json");
        self::assertCount(2, $reports);
        $report = json_decode(file_get_contents(end($reports)), true);
        self::assertSame($removed, $report["documents"][0]["document"]);
        self::assertSame([$student], $report["advising_students_disposed_after_backup"]);
        self::assertSame(0, fileperms(end($reports)) & 0077);
        self::assertStringNotContainsString("Fictional encrypted document bytes", json_encode($applied));
        $this->expectException(\RuntimeException::class);
        $check->check($destination, "another-campus", false, $budget);
    }
}
