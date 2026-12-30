<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Application\Console\MaintenanceCommandPolicy;
use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\Backup\BackupManifest;
use Domain\Shared\Backup\BackupPausedException;
use Infrastructure\Backup\BackupConfiguration;
use Infrastructure\Backup\BackupRuntime;
use Infrastructure\Backup\BackupStatusFile;
use Infrastructure\Backup\SqlBackupDispositions;
use Infrastructure\Operations\LocalHistoryAnchorStorage;
use Symfony\Component\Console\Output\OutputInterface;

use function Codefy\Framework\Helpers\env;

/** Trusted deployment operator only. No browser endpoint or account impersonation. */
final class BackupCommand extends ConsoleCommand
{
    private const array ACTIONS = [
        "init",
        "capture",
        "list",
        "restore",
        "status",
        "retention",
        "hold",
        "release-hold",
        "restore-check",
        "rotate-password",
        "drill",
        "cutover-check",
    ];

    /** Options each action requires, then options it also accepts. */
    private const array OPTIONS = [
        "init" => [[], []],
        "list" => [[], []],
        "status" => [[], []],
        "capture" => [[], ["quiesced", "online"]],
        "restore" => [["snapshot", "destination"], []],
        "retention" => [[], ["apply", "reason", "scheduled"]],
        "hold" => [["snapshot", "reason"], []],
        "release-hold" => [["snapshot", "reason"], []],
        "restore-check" => [["restored"], ["apply"]],
        "rotate-password" => [["new-password-file", "reason"], []],
        "drill" => [["snapshot", "destination"], []],
        "cutover-check" => [["snapshot", "destination", "cutover-file"], []],
    ];

    /** Completed checks whose outcome is a refusal. */
    private const array REFUSED = ["drill_failed", "cutover_refused", "online_bundle_not_a_cutover_boundary"];

    /** A scheduled backup older than this is reported as stale. */
    private const int STALE_SECONDS = 129600;

    protected string $name = "sis:backup";
    protected string $description = "Create encrypted backups, manage retention or restore an isolated recovery copy.";
    protected array $options = [
        [
            "action",
            null,
            "required",
            "init, capture, list, restore, status, retention, hold, release-hold, restore-check, " .
            "rotate-password, drill or cutover-check.",
            "list",
        ],
        [
            "config-file",
            null,
            "required",
            "Private operator JSON file; defaults to SIS_BACKUP_CONFIG_FILE.",
        ],
        [
            "quiesced",
            null,
            "none",
            "Attest that workers and every application/administrative writer are paused.",
        ],
        [
            "online",
            null,
            "none",
            "Capture while the SIS stays open (disaster recovery; not a cutover boundary).",
        ],
        [
            "snapshot",
            null,
            "required",
            "Exact 64-character completed-bundle snapshot reference.",
        ],
        [
            "destination",
            null,
            "required",
            "New isolated directory below an owned private recovery directory.",
        ],
        [
            "restored",
            null,
            "required",
            "A verified isolated restore directory to check before promotion.",
        ],
        [
            "apply",
            null,
            "none",
            "Carry out the previewed retention or restore-check removals.",
        ],
        [
            "reason",
            null,
            "required",
            "Reason for a hold, release or retention run (up to 500 characters).",
        ],
        [
            "scheduled",
            null,
            "none",
            "Scheduler retention run; records a fixed reason.",
        ],
        [
            "new-password-file",
            null,
            "required",
            "Private file holding the new repository password (rotate-password).",
        ],
        [
            "cutover-file",
            null,
            "required",
            "Independent checkpoint captured from the drained source at the proposed cutover.",
        ],
        [
            "json",
            null,
            "none",
            "Emit fixed status and opaque backup references only.",
        ],
    ];

    protected function configure(): void
    {
        parent::configure();
        $this->getDefinition()->getOption('action')->setDefault('list');
    }

    public function handle(): int
    {
        try {
            $action = $this->getOptions("action");
            $path =
            $this->getOptions("config-file") ??
            $this->codefy->configContainer->getConfigKey(
                "backups.configuration_file",
            );
            $values = [];
            foreach (["snapshot", "destination", "restored", "reason", "new-password-file", "cutover-file"] as $name) {
                $value = $this->getOptions($name);
                if ($value !== null) {
                    if (!is_string($value) || $value === "") {
                        throw new \InvalidArgumentException();
                    }
                    $values[$name] = $value;
                }
            }
            foreach (["quiesced", "online", "apply", "scheduled"] as $name) {
                if ($this->getOptions($name) === true) {
                    $values[$name] = true;
                }
            }
            if (!in_array($action, self::ACTIONS, true) || !is_string($path) || $path === "") {
                throw new \InvalidArgumentException();
            }
            [$required, $optional] = self::OPTIONS[$action];
            $snapshot = $values["snapshot"] ?? null;
            $destination = $values["destination"] ?? null;
            $restored = $values["restored"] ?? null;
            $reason = $values["reason"] ?? null;
            $quiesced = isset($values["quiesced"]);
            $online = isset($values["online"]);
            $apply = isset($values["apply"]);
            $scheduled = isset($values["scheduled"]);
            if (
                array_diff($required, array_keys($values)) !== [] ||
                array_diff(array_keys($values), [...$required, ...$optional]) !== [] ||
                ($action === "capture" && $quiesced === $online) ||
                ($scheduled && (!$apply || $reason !== null)) ||
                ($action === "retention" && $apply && !$scheduled && $reason === null) ||
                ($action === "retention" && !$apply && $reason !== null)
            ) {
                throw new \InvalidArgumentException();
            }
            if (is_string($snapshot)) {
                BackupManifest::snapshot($snapshot);
            }
        } catch (\Throwable) {
            return $this->result(["status" => "invalid_input"], self::INVALID);
        }
        $config = null;
        try {
            $keyring = env("EVENT_HISTORY_KEYS_FILE");
            $config = BackupConfiguration::load(
                $path,
                $this->codefy->basePath(),
                is_string($keyring) ? $keyring : null,
                $action === "capture",
            );
            $runtime = $this->codefy->make(BackupRuntime::class);
            $budget = $config->budget();
            $result = match ($action) {
                "init" => $this->initializeRepository(
                    $runtime,
                    $config,
                    $budget,
                ),
                "list" => [
                    "status" => "listed",
                    "items" => $runtime->engine($config)->recent($budget),
                ],
                "capture" => $online
                ? $runtime->service($config)->captureOnline($config->plan, $budget)
                : $runtime
                    ->service($config)
                    ->capture($config->plan, $budget, $quiesced),
                "restore" => $runtime
                    ->service($config)
                    ->restore(
                        $snapshot,
                        $destination,
                        $config->plan->scope,
                        $budget,
                    ),
                "status" => $this->status($runtime, $config, $budget),
                "retention" => $runtime->catalog($config)->retention(
                    $config->retention,
                    $apply,
                    $scheduled ? "Scheduled retention" : $reason,
                    new \DateTimeImmutable("now", new \DateTimeZone("UTC")),
                    $budget,
                ),
                "hold" => $runtime->catalog($config)->hold($snapshot, $reason, $budget),
                "release-hold" => $runtime->catalog($config)->release($snapshot, $reason, $budget),
                "restore-check" => $runtime
                    ->restoreCheck($config, $this->codefy->make(SqlBackupDispositions::class))
                    ->check($restored, $config->plan->scope, $apply, $budget),
                "rotate-password" => $runtime
                    ->rotation($config)
                    ->rotate($values["new-password-file"], $reason, $budget),
                "drill", "cutover-check" => $runtime
                    ->drill(
                        $config,
                        is_string($keyring) ? $keyring : null,
                        $this->codefy->make(LocalHistoryAnchorStorage::class),
                        $this->codefy->make(SqlBackupDispositions::class),
                    )
                    ->drill($snapshot, $destination, $budget, $values["cutover-file"] ?? null),
            };
            if (in_array($result["status"], self::REFUSED, true)) {
                return $this->result($result, self::FAILURE);
            }
            $this->remember($config, $action, $online, "captured");
            return $this->result($result, self::SUCCESS);
        } catch (BackupPausedException) {
            $this->remember($config, $action, $online, "skipped_maintenance");
            return $this->result(["status" => "skipped_maintenance"], MaintenanceCommandPolicy::PAUSED);
        } catch (\Throwable) {
            $this->remember($config, $action, $online, "not_completed");
            // No paths, process stderr, DSNs, credentials, manifests, keys or nested exceptions leave this boundary.
            return $this->result(["status" => "not_completed"], self::FAILURE);
        }
    }

    private function remember(?BackupConfiguration $config, string $action, bool $online, string $result): void
    {
        if ($config === null || $action !== "capture") {
            return;
        }
        try {
            new BackupStatusFile($config->workDirectory)->write(
                $online ? "online" : "quiesced",
                $result,
                new \DateTimeImmutable("now", new \DateTimeZone("UTC")),
            );
        } catch (\Throwable) {
            // The status note is advisory; the repository remains the record of completed bundles.
        }
    }

    private function status(BackupRuntime $runtime, BackupConfiguration $config, BackupBudget $budget): array
    {
        $summary = $runtime->catalog($config)->status($budget);
        $schedule = $this->codefy->configContainer->getConfigKey("backups.schedule", "");
        $scheduled = is_string($schedule) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $schedule) === 1;
        $next = null;
        if ($scheduled) {
            $now = new \DateTimeImmutable();
            $candidate = $now->setTime((int) substr($schedule, 0, 2), (int) substr($schedule, 3, 2));
            $next = ($candidate <= $now ? $candidate->modify("+1 day") : $candidate)->format(DATE_ATOM);
        }
        $last = $summary["last_completed_at"];
        return [
            "status" => "status",
            ...$summary,
            "last_attempt" => new BackupStatusFile($config->workDirectory)->read(),
            "scheduled" => $scheduled,
            "next_scheduled_at" => $next,
            "stale" => $scheduled && ($last === null || strtotime($last) < time() - self::STALE_SECONDS),
            "retention" => [
                "keep_daily" => $config->retention->daily,
                "keep_weekly" => $config->retention->weekly,
                "keep_monthly" => $config->retention->monthly,
            ],
        ];
    }

    private function initializeRepository(
        BackupRuntime $runtime,
        BackupConfiguration $config,
        BackupBudget $budget,
    ): array {
        $runtime->engine($config)->initialize($budget);
        return ["status" => "initialized"];
    }

    private function result(array $result, int $status): int
    {
        if ($this->getOptions("json") === true) {
            $this->output->writeln(
                json_encode($result, JSON_THROW_ON_ERROR),
                OutputInterface::OUTPUT_RAW,
            );
            return $status;
        }
        $this->terminalRaw(
            match ($result["status"]) {
                "initialized"
                    => "Encrypted backup repository initialized. Retain its independent recovery password.",
                "captured" => ($result["mode"] ?? "quiesced") === "online"
                    ? "Online encrypted bundle captured for disaster recovery (not a cutover boundary)."
                    : "Encrypted database/private-file bundle captured with a retained history checkpoint.",
                "listed" => "Recent completed encrypted backup bundles:",
                "restored"
                    => "Isolated recovery package verified. No application database was changed or activated.",
                "status" => "Backup status:",
                "retention_preview" => "Retention preview. Nothing was removed; repeat with --apply and --reason.",
                "retention_applied" => "Retention applied. Whole bundles outside the policy were removed.",
                "held" => "Bundle held. Retention will keep it until the hold is released.",
                "released" => "Hold released. Retention applies to this bundle again.",
                "restore_check_preview"
                    => "Restore check preview. Nothing was removed; a private report was written in the restore.",
                "restore_check_applied"
                    => "Removed files were taken out of the isolated restore only. A private report was written.",
                "rotated"
                    => "Repository password rotated. The new key opened the repository before the old key was removed.",
                "drill_passed"
                    => "Restore drill passed. The disposable database was checked read-only and left for review.",
                "drill_failed"
                    => "Restore drill failed a check. Keep the copy isolated and review the private drill report.",
                "cutover_ready"
                    => "Cutover check passed: the restored candidate matches the backup and the drained source.",
                "cutover_refused"
                    => "Cutover refused. The candidate does not match the drained source; keep it isolated.",
                "online_bundle_not_a_cutover_boundary"
                    => "Online bundles serve disaster recovery only. Capture a quiesced bundle for a cutover.",
                "skipped_maintenance"
                    => "Maintenance is active, so the online backup was skipped. Use --quiesced during maintenance.",
                "invalid_input"
                    => "Use --action=init|list|capture|restore|status|retention|hold|release-hold|restore-check " .
                    "and a private --config-file. Capture needs --quiesced or --online; restore needs --snapshot " .
                    "and --destination; holds need --snapshot and --reason; retention --apply needs --reason; " .
                    "restore-check needs --restored.",
                default
                    => "Backup operation not completed. Check the documented private configuration, tools, " .
                    "boundary and limits. Preserve incomplete recovery output for review.",
            },
        );
        foreach ($result["checks"] ?? [] as $check => $outcome) {
            $this->terminalRaw(str_replace("_", " ", ucfirst($check)) . ": " . $outcome);
        }
        foreach (["bundle", "snapshot", "mode", "cutover", "added_key", "removed_key"] as $field) {
            if (isset($result[$field]) && is_string($result[$field])) {
                $this->terminalRaw(ucfirst($field) . ": " . $result[$field]);
            }
        }
        foreach ($result["items"] ?? [] as $item) {
            $this->terminalRaw($item["snapshot"] . " " . $item["time"]);
        }
        foreach ($result["remove"] ?? [] as $item) {
            $this->terminalRaw("Remove: " . $item["snapshot"] . " " . $item["time"]);
        }
        foreach (
            [
                "kept", "held", "incomplete", "complete_bundles", "last_completed_at", "last_completed_mode",
                "last_incomplete_at", "holds", "next_scheduled_at", "documents_found", "documents_removed",
                "advising_after_backup", "tables", "rows",
            ] as $field
        ) {
            if (array_key_exists($field, $result) && $result[$field] !== null) {
                $this->terminalRaw(str_replace("_", " ", ucfirst($field)) . ": " . $result[$field]);
            }
        }
        if (($result["stale"] ?? false) === true) {
            $this->terminalRaw("Warning: no completed backup in the last 36 hours.");
        }
        return $status;
    }
}
