<?php

declare(strict_types=1);

namespace Infrastructure\Backup;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\Backup\BackupDispositions;
use Domain\Shared\Backup\BackupEngine;
use Domain\Shared\Backup\BackupFiles;
use Domain\Shared\Backup\BackupManifest;
use RuntimeException;

/**
 * Before promoting an isolated restore, finds the files it would bring back that the live system removed after
 * the backup, and (with apply) removes them from the ISOLATED restore tree only. Live files are never touched.
 * Advising records live in the database export, so they are reported for the reviewed removal to be repeated after
 * promotion; the export is never edited. Output and report hold opaque references only.
 */
final readonly class RestoreDispositionCheck
{
    private const string DOCUMENT =
    '~/admissions/documents/([0-7][0-9A-HJKMNP-TV-Z]{25})/([0-7][0-9A-HJKMNP-TV-Z]{25})' .
    '\.protected(?:\.location|\.placement)?$~D';

    public function __construct(
        private BackupEngine $engine,
        private BackupFiles $files,
        private BackupDispositions $dispositions,
        private PrivateBackupPaths $paths,
    ) {
    }

    public function check(
        string $destination,
        string $scope,
        bool $apply,
        BackupBudget $budget,
        ?DateTimeImmutable $now = null,
    ): array {
        return $this->files->exclusively(function () use ($destination, $scope, $apply, $budget, $now): array {
            $this->paths->directory($destination);
            $marker = json_decode(
                $this->paths->secret($destination . "/verified.json", 4096),
                true,
                4,
                JSON_THROW_ON_ERROR,
            );
            if (
                !is_array($marker) || ($marker["status"] ?? null) !== "verified" ||
                !is_string($marker["snapshot"] ?? null) || file_exists($destination . "/incomplete.json")
            ) {
                throw new RuntimeException("Check only a verified isolated restore.");
            }
            BackupManifest::snapshot($marker["snapshot"]);
            $manifest = $this->engine->read($marker["snapshot"], $budget);
            if (
                !hash_equals($manifest->data["scope"], $scope) ||
                ($marker["bundle"] ?? null) !== $manifest->data["id"]
            ) {
                throw new RuntimeException("The restore belongs to a different bundle or installation scope.");
            }
            $captured = new DateTimeImmutable($manifest->capturedAt());
            $removed = [];
            foreach ($this->dispositions->removedDocuments($budget->files) as $row) {
                $removed[$row["application"] . "/" . $row["document"]] = $row;
            }
            $advising = $this->dispositions->advisingDisposedSince($captured->getTimestamp(), $budget->files);
            $root = $destination . "/files";
            $real = realpath($root);
            $found = [];
            if ($real !== false && is_dir($root) && !is_link($root)) {
                $seen = 0;
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY,
                );
                foreach ($iterator as $item) {
                    $budget->remaining();
                    if (++$seen > $budget->files * 4) {
                        throw new RuntimeException("The restored file tree exceeds its allowance.");
                    }
                    $path = $item->getPathname();
                    if (
                        $item->isLink() || !$item->isFile() ||
                        preg_match(self::DOCUMENT, $path, $match) !== 1
                    ) {
                        continue;
                    }
                    $key = $match[1] . "/" . $match[2];
                    if (isset($removed[$key])) {
                        $found[$key][] = $path;
                    }
                }
            }
            $deleted = 0;
            if ($apply) {
                foreach ($found as $paths) {
                    foreach ($paths as $path) {
                        $file = realpath($path);
                        if ($file === false || !str_starts_with($file, $real . "/") || is_link($path)) {
                            throw new RuntimeException("A restored file left the isolated restore tree.");
                        }
                        if (!unlink($file)) {
                            throw new RuntimeException("A restored file could not be removed.");
                        }
                    }
                    $deleted++;
                }
            }
            $at = ($now ?? new DateTimeImmutable("now", new DateTimeZone("UTC")))
                ->setTimezone(new DateTimeZone("UTC"));
            $report = [
                "status" => $apply ? "restore_check_applied" : "restore_check_preview",
                "bundle" => $manifest->data["id"],
                "captured_at" => $manifest->capturedAt(),
                "mode" => $manifest->mode(),
                "checked_at" => $at->format("Y-m-d\TH:i:s\Z"),
                "documents" => array_map(
                    static fn(string $key): array => [
                        "application" => $removed[$key]["application"],
                        "document" => $removed[$key]["document"],
                        "files" => count($found[$key]),
                        "removed_from_restore" => $apply,
                    ],
                    array_keys($found),
                ),
                "advising_students_disposed_after_backup" => $advising,
                "live_changed" => false,
            ];
            $this->paths->newFile(
                $destination . "/restore-check-" . $at->format("Ymd\THis\Z") . ($apply ? "-applied" : "") .
                    ".json",
                json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n",
            );
            return [
                "status" => $report["status"],
                "bundle" => $report["bundle"],
                "mode" => $report["mode"],
                "documents_found" => count($found),
                "documents_removed" => $deleted,
                "advising_after_backup" => count($advising),
                "live_changed" => false,
            ];
        });
    }
}
