<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use Domain\Admissions\Repository\AdmissionDocumentRepository;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Throwable;

/** Server/operator initiated placement only. No evidence, status or historical decision is changed. */
final readonly class AdmissionDocumentArchiveWorker
{
    public function __construct(
        private AdmissionDocumentRepository $documents,
        private AdmissionDocumentContent $content,
        private AdmissionDocumentArchive $archive,
    ) {
    }

    public function run(
        string $mode,
        int $limit = 1,
        ?EntityId $after = null,
    ): array {
        if (
            !in_array($mode, ["offload", "cache"], true) ||
            $limit < 1 ||
            $limit > 3
        ) {
            throw new InvalidArgumentException(
                "Use offload or cache and a limit of one through three.",
            );
        }
        $rows = $this->documents->storageCandidates($after, $limit + 1);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $r = [
            "examined" => 0,
            "changed" => 0,
            "skipped" => 0,
            "pending" => 0,
            "next_after" => null,
        ];
        foreach ($rows as $row) {
            $r["examined"]++;
            try {
                $meta = $this->content->metadata($row);
                if ($mode === "offload" && $row["status"] !== "ready") {
                    $r["skipped"]++;
                    continue;
                }
                if ($mode === "offload") {
                    // Authenticate actual source bytes before placing a copy outside this installation.
                    $this->content->read($row);
                }
                $changed = $this->archive->{$mode}(
                    new EntityId($row["application_id"]),
                    new EntityId($row["id"]),
                );
                $r[$changed ? "changed" : "skipped"]++;
            } catch (Throwable) {
                $r["pending"]++;
            }
        }
        if ($more && $rows !== []) {
            $r["next_after"] = $rows[array_key_last($rows)]["id"];
        }
        return $r;
    }

    public function verify(BackupBudget $budget): void
    {
        $this->archive->assertBackupReady($budget);
    }
}
