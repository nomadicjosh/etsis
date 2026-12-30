<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\Backup\BackupEngine;
use Domain\Shared\Backup\BackupManifest;
use Domain\Shared\ValueObject\EntityId;

/** In-memory repository listing for retention tests; only catalog, record, forget and prune are used. */
final class FakeBackupCatalogEngine implements BackupEngine
{
    /** @var list<array{id:string,time:string,tags:list<string>}> */
    public array $snapshots = [];
    public array $forgotten = [];
    public array $records = [];
    public int $prunes = 0;

    public function bundle(string $time, bool $complete = true): string
    {
        $id = EntityId::generate()->value;
        foreach ($complete ? ["database", "files", "complete"] : ["database"] as $part) {
            $this->snapshots[] = [
                "id" => hash("sha256", $id . $part),
                "time" => $time,
                "tags" => ["etsis", "bundle:" . $id, "part:" . $part],
            ];
        }
        return $id;
    }

    public function mark(string $bundle, string $part, string $time): void
    {
        $this->snapshots[] = [
            "id" => hash("sha256", $bundle . $part . $time),
            "time" => $time,
            "tags" => ["etsis", "bundle:" . $bundle, "part:" . $part],
        ];
    }

    public function bundles(): array
    {
        $ids = [];
        foreach ($this->snapshots as $s) {
            if (in_array("part:database", $s["tags"], true)) {
                $ids[] = substr($s["tags"][1], 7);
            }
        }
        return $ids;
    }

    public function parts(string $bundle): array
    {
        return array_filter(
            $this->snapshots,
            static fn(array $s): bool => in_array("bundle:" . $bundle, $s["tags"], true)
                && array_intersect(["part:database", "part:files", "part:complete"], $s["tags"]) !== [],
        );
    }

    public function catalog(BackupBudget $budget): array
    {
        return array_reverse($this->snapshots);
    }

    public function record(string $part, ?string $bundle, array $data, BackupBudget $budget): string
    {
        $this->records[] = $data;
        return str_repeat("f", 64);
    }

    public function forget(array $snapshots, BackupBudget $budget): void
    {
        $this->forgotten = [...$this->forgotten, ...$snapshots];
        $this->snapshots = array_values(array_filter(
            $this->snapshots,
            static fn(array $s): bool => !in_array($s["id"], $snapshots, true),
        ));
    }

    public function prune(BackupBudget $budget): void
    {
        $this->prunes++;
    }

    public function readRecord(string $snapshot, BackupBudget $budget): array
    {
        return [];
    }

    public function initialize(BackupBudget $budget): void
    {
    }

    public function driver(): string
    {
        return "sqlite";
    }

    public function database(string $bundle, BackupBudget $budget): string
    {
        throw new \LogicException();
    }

    public function files(string $bundle, array $paths, BackupBudget $budget): string
    {
        throw new \LogicException();
    }

    public function databaseDigest(string $snapshot, BackupBudget $budget): array
    {
        throw new \LogicException();
    }

    public function commit(BackupManifest $manifest, BackupBudget $budget): string
    {
        throw new \LogicException();
    }

    public function read(string $snapshot, BackupBudget $budget): BackupManifest
    {
        throw new \LogicException();
    }

    public function restore(BackupManifest $manifest, string $destination, BackupBudget $budget): void
    {
        throw new \LogicException();
    }

    public function recent(BackupBudget $budget): array
    {
        return [];
    }
}
