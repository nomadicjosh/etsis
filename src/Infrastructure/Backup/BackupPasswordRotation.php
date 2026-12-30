<?php

declare(strict_types=1);

namespace Infrastructure\Backup;

use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\Backup\BackupFiles;
use RuntimeException;

/**
 * Repository password rotation: add the new key, prove the repository opens with it, and only then remove the
 * previous key. A failed proof leaves the previous key in place. Passwords stay in private files.
 */
final readonly class BackupPasswordRotation
{
    public function __construct(
        private BackupConfiguration $config,
        private BackupFiles $files,
        private PrivateBackupPaths $paths,
    ) {
    }

    public function rotate(string $newPasswordFile, ?string $reason, BackupBudget $budget): array
    {
        $reason = trim((string) $reason);
        if ($reason === "" || mb_strlen($reason) > 500 || preg_match('/[\x00-\x1f\x7f]/', $reason) === 1) {
            throw new \InvalidArgumentException("Give a reason of up to 500 characters.");
        }
        $new = $this->config->replacementPassword($newPasswordFile);
        return $this->files->exclusively(function () use ($new, $reason, $budget): array {
            $current = new ResticProcess($this->config);
            $before = $this->keys($current, $budget);
            $previous = array_values(array_filter($before, static fn(array $key): bool => $key["current"]));
            if (count($previous) !== 1) {
                throw new RuntimeException("The current repository key could not be identified.");
            }
            $old = $previous[0]["id"];
            $current->run(["key", "add", "--new-password-file=" . $new], $budget);
            $rotated = $this->config->withPasswordFile($new);
            $next = new ResticProcess($rotated);
            $next->run(["cat", "config"], $budget);
            $after = $this->keys($next, $budget);
            $opened = array_values(array_filter($after, static fn(array $key): bool => $key["current"]));
            if (
                count($opened) !== 1 ||
                $opened[0]["id"] === $old ||
                !in_array($old, array_column($after, "id"), true)
            ) {
                throw new RuntimeException("The new repository password was not verified.");
            }
            $next->run(["key", "remove", $old], $budget);
            if (in_array($old, array_column($this->keys($next, $budget), "id"), true)) {
                throw new RuntimeException("The previous repository key is still present.");
            }
            $engine = new ResticBackupEngine(
                $rotated,
                $next,
                new NativeDatabaseSource([], []),
                $this->paths,
            );
            $record = $engine->record("rotation", null, [
                "action" => "rotation",
                "reason" => $reason,
                "rotated_at" => gmdate("Y-m-d\\TH:i:s\\Z"),
                "added_key" => $opened[0]["id"],
                "removed_key" => $old,
            ], $budget);
            return [
                "status" => "rotated",
                "added_key" => $opened[0]["id"],
                "removed_key" => $old,
                "snapshot" => $record,
            ];
        });
    }

    /** @return list<array{id:string,current:bool}> */
    private function keys(ResticProcess $process, BackupBudget $budget): array
    {
        $rows = json_decode($process->run(["key", "list"], $budget), true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || !array_is_list($rows) || $rows === [] || count($rows) > 100) {
            throw new RuntimeException("Unexpected repository key listing.");
        }
        $keys = [];
        foreach ($rows as $row) {
            if (
                !is_array($row) ||
                !is_string($row["id"] ?? null) ||
                preg_match('/^[a-f0-9]{8,64}$/D', $row["id"]) !== 1 ||
                !is_bool($row["current"] ?? null)
            ) {
                throw new RuntimeException("Unexpected repository key listing.");
            }
            $keys[] = ["id" => $row["id"], "current" => $row["current"]];
        }
        return $keys;
    }
}
