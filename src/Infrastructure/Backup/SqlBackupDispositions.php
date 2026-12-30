<?php

declare(strict_types=1);

namespace Infrastructure\Backup;

use Domain\Shared\Backup\BackupDispositions;
use Infrastructure\Persistence\SqlRecords;
use RuntimeException;

/** Reads the live disposal facts by reference; it never reads protected metadata, names or reasons. */
final readonly class SqlBackupDispositions implements BackupDispositions
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function removedDocuments(int $limit): array
    {
        if (!$this->sql->tableExists("sis_admission_documents")) {
            return [];
        }
        $rows = $this->sql->fetch(
            "SELECT id, application_id FROM sis_admission_documents WHERE status IN ('purging', 'purged') ORDER BY id",
            [],
            $limit + 1,
        );
        if (count($rows) > $limit) {
            throw new RuntimeException("The removed-document check exceeds its allowance.");
        }
        return array_map(
            static fn(array $row): array => [
                "application" => (string) $row["application_id"],
                "document" => (string) $row["id"],
            ],
            $rows,
        );
    }

    public function advisingDisposedSince(int $since, int $limit): array
    {
        if (!$this->sql->tableExists("sis_advising_retention_decisions")) {
            return [];
        }
        $rows = $this->sql->fetch(
            "SELECT DISTINCT student_id FROM sis_advising_retention_decisions " .
                "WHERE action = 'dispose' AND decided_at >= ? ORDER BY student_id",
            [$since],
            $limit + 1,
        );
        if (count($rows) > $limit) {
            throw new RuntimeException("The advising disposal check exceeds its allowance.");
        }
        return array_map(static fn(array $row): string => (string) $row["student_id"], $rows);
    }
}
