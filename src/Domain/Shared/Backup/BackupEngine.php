<?php

declare(strict_types=1);

namespace Domain\Shared\Backup;

interface BackupEngine
{
    public function initialize(BackupBudget $budget): void;

    public function driver(): string;

    public function database(string $bundle, BackupBudget $budget): string;

    /** @param list<string> $paths */
    public function files(
        string $bundle,
        array $paths,
        BackupBudget $budget,
    ): string;

    /** @return array{sha256:string,bytes:int} */
    public function databaseDigest(
        string $snapshot,
        BackupBudget $budget,
    ): array;

    public function commit(
        BackupManifest $manifest,
        BackupBudget $budget,
    ): string;

    public function read(
        string $snapshot,
        BackupBudget $budget,
    ): BackupManifest;

    public function restore(
        BackupManifest $manifest,
        string $destination,
        BackupBudget $budget,
    ): void;

    /** @return list<array{snapshot:string,time:string}> */
    public function recent(BackupBudget $budget): array;

    /**
     * Every snapshot this installation's tooling wrote, newest first, bounded.
     *
     * @return list<array{id:string,time:string,tags:list<string>}>
     */
    public function catalog(BackupBudget $budget): array;

    /** Retain a small private record (hold, release, retention run) inside the encrypted repository. */
    public function record(
        string $part,
        ?string $bundle,
        array $data,
        BackupBudget $budget,
    ): string;

    /** @return array<string,mixed> */
    public function readRecord(string $snapshot, BackupBudget $budget): array;

    /** @param list<string> $snapshots exact references only */
    public function forget(array $snapshots, BackupBudget $budget): void;

    public function prune(BackupBudget $budget): void;
}
