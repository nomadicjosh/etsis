<?php

declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\Backup\BackupCatalog;
use Domain\Shared\Backup\BackupEngine;
use Domain\Shared\Backup\BackupFiles;
use Domain\Shared\Backup\BackupManifest;
use Domain\Shared\Backup\BackupRetention;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class BackupRetentionTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . "/Support/FakeBackupCatalogEngine.php";
    }

    private static function bundle(string $id, string $time, bool $held = false): array
    {
        return ["bundle" => $id, "time" => new DateTimeImmutable($time), "held" => $held];
    }

    public function testGrandfatherFatherSonKeepsTheNewestOfEachDayWeekAndMonthPlusHeldBundles(): void
    {
        $bundles = [
            self::bundle("today-late", "2026-12-30T05:00:00Z"),
            self::bundle("today-early", "2026-12-30T01:00:00Z"),
            self::bundle("yesterday", "2026-12-29T02:00:00Z"),
            self::bundle("last-week", "2026-12-21T02:00:00Z"),
            self::bundle("last-month", "2026-11-15T02:00:00Z"),
            self::bundle("old-held", "2025-01-15T02:00:00Z", true),
            self::bundle("old", "2025-01-10T02:00:00Z"),
        ];
        $keep = new BackupRetention(2, 2, 2)->keep($bundles);
        sort($keep);
        self::assertSame(["last-month", "last-week", "old-held", "today-late", "yesterday"], $keep);
        self::assertEqualsCanonicalizing(["today-late", "old-held"], new BackupRetention(1, 0, 0)->keep($bundles));
    }

    public function testTheNewestBundleIsAlwaysKeptAndCountsAreBounded(): void
    {
        self::assertSame(["only"], new BackupRetention(0, 0, 1)->keep([self::bundle("only", "2020-01-01T00:00:00Z")]));
        $this->expectException(\InvalidArgumentException::class);
        new BackupRetention(0, 0, 0);
    }

    public function testManifestFormatTwoRecordsTheCaptureModeAndFormatOneReadsAsQuiesced(): void
    {
        $id = EntityId::generate()->value;
        $data = [
            "format" => 1,
            "id" => $id,
            "scope" => "fictional-campus",
            "release" => "fictional-release",
            "driver" => "sqlite",
            "database" => str_repeat("a", 64),
            "files" => str_repeat("b", 64),
            "database_digest" => ["sha256" => str_repeat("c", 64), "bytes" => 10],
            "inventory" => [["path" => "/private/file", "bytes" => 1, "sha256" => str_repeat("d", 64)]],
            "anchor" => [
                "format" => 1,
                "id" => $id,
                "scope" => "fictional-campus",
                "captured_at" => "2026-12-30T02:00:00Z",
                "inventory" => ["streams" => 0, "events" => 0, "operations" => 0, "digest" => str_repeat("e", 64)],
            ],
        ];
        self::assertSame("quiesced", new BackupManifest($data)->mode());
        self::assertSame("online", new BackupManifest(["format" => 2, "mode" => "online"] + $data)->mode());
        self::assertSame("2026-12-30T02:00:00Z", new BackupManifest($data)->capturedAt());
        $invalid = [["format" => 2] + $data, ["format" => 2, "mode" => "paused"] + $data, ["mode" => "online"] + $data];
        foreach ($invalid as $bad) {
            try {
                new BackupManifest($bad);
                self::fail("An invalid capture mode was accepted.");
            } catch (\RuntimeException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testCatalogRemovesWholeBundlesKeepsHoldsAndOnlyOldIncompleteComponents(): void
    {
        $engine = new \Tests\Support\FakeBackupCatalogEngine();
        $newest = $engine->bundle("2026-12-30T02:00:00+00:00");
        $middle = $engine->bundle("2026-12-29T02:00:00+00:00");
        $held = $engine->bundle("2026-12-28T02:00:00+00:00");
        $engine->mark($held, "hold", "2026-12-28T03:00:00+00:00");
        $released = $engine->bundle("2026-12-27T02:00:00+00:00");
        $engine->mark($released, "hold", "2026-12-27T03:00:00+00:00");
        $engine->mark($released, "release", "2026-12-27T04:00:00+00:00");
        $oldIncomplete = $engine->bundle("2026-12-20T02:00:00+00:00", false);
        $freshIncomplete = $engine->bundle("2026-12-30T01:00:00+00:00", false);
        $files = $this->createStub(BackupFiles::class);
        $files->method("exclusively")->willReturnCallback(static fn(callable $operation) => $operation());
        $catalog = new BackupCatalog($engine, $files);
        $now = new DateTimeImmutable("2026-12-30T06:00:00Z");
        $budget = new BackupBudget(10, 100, 10);
        $preview = $catalog->retention(new BackupRetention(1, 0, 0), false, null, $now, $budget);
        self::assertSame("retention_preview", $preview["status"]);
        self::assertEqualsCanonicalizing(
            [$middle, $released],
            array_column($preview["remove"], "bundle"),
        );
        self::assertSame(1, $preview["incomplete"]);
        self::assertSame([], $engine->forgotten);
        $applied = $catalog->retention(new BackupRetention(1, 0, 0), true, "Fictional cleanup.", $now, $budget);
        self::assertSame("retention_applied", $applied["status"]);
        $left = $engine->bundles();
        self::assertEqualsCanonicalizing([$newest, $held, $freshIncomplete], $left);
        foreach ([$newest, $held] as $bundle) {
            self::assertCount(3, $engine->parts($bundle), "A kept manifest lost a component.");
        }
        self::assertSame(1, $engine->prunes);
        self::assertSame("Fictional cleanup.", $engine->records[0]["reason"]);
        $this->expectException(\InvalidArgumentException::class);
        $catalog->retention(new BackupRetention(1, 0, 0), true, " ", $now, $budget);
    }
}
