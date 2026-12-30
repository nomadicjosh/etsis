<?php

declare(strict_types=1);

namespace Domain\Shared\Backup;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Bundle-aware retention and holds over the encrypted repository. Holds and retention runs are retained as private
 * records inside the repository itself, so they survive the loss of the SIS database. Removal always takes every
 * component of a bundle together, so no completed manifest is ever stranded. Repository locks are never broken.
 */
final readonly class BackupCatalog
{
    /** Component snapshots without a completed manifest are left this long for an uncertain final commit. */
    public const int INCOMPLETE_GRACE_SECONDS = 172800;

    public function __construct(private BackupEngine $engine, private BackupFiles $files)
    {
    }

    public function hold(string $snapshot, string $reason, BackupBudget $budget): array
    {
        return $this->mark("hold", $snapshot, $reason, $budget);
    }

    public function release(string $snapshot, string $reason, BackupBudget $budget): array
    {
        return $this->mark("release", $snapshot, $reason, $budget);
    }

    /**
     * Preview (apply=false) or remove whole bundles outside the retention policy. Incomplete component snapshots
     * older than the grace period are removed too. Held bundles and the newest complete bundle always stay.
     */
    public function retention(
        BackupRetention $policy,
        bool $apply,
        ?string $reason,
        DateTimeImmutable $now,
        BackupBudget $budget,
    ): array {
        if ($apply) {
            self::reason($reason);
        }
        return $this->files->exclusively(function () use ($policy, $apply, $reason, $now, $budget): array {
            $state = $this->state($budget);
            $complete = [];
            foreach ($state["bundles"] as $id => $bundle) {
                if ($bundle["complete"] !== null) {
                    $complete[] = ["bundle" => $id, "time" => $bundle["time"], "held" => $bundle["held"]];
                }
            }
            $keep = array_flip($policy->keep($complete));
            $remove = [];
            $incomplete = [];
            $limit = $now->getTimestamp() - self::INCOMPLETE_GRACE_SECONDS;
            foreach ($state["bundles"] as $id => $bundle) {
                if ($bundle["complete"] === null) {
                    if ($bundle["time"]->getTimestamp() < $limit && !$bundle["held"]) {
                        $incomplete[] = $id;
                    }
                } elseif (!isset($keep[$id])) {
                    $remove[] = $id;
                }
            }
            $snapshots = [];
            foreach ([...$remove, ...$incomplete] as $id) {
                array_push(
                    $snapshots,
                    ...$state["bundles"][$id]["parts"],
                    ...$state["bundles"][$id]["records"],
                );
            }
            $result = [
                "status" => $apply ? "retention_applied" : "retention_preview",
                "kept" => count($keep),
                "held" => count(array_filter($state["bundles"], static fn(array $b): bool => $b["held"])),
                "remove" => array_map(
                    fn(string $id): array => [
                        "bundle" => $id,
                        "snapshot" => $state["bundles"][$id]["complete"],
                        "time" => $this->format($state["bundles"][$id]["time"]),
                    ],
                    $remove,
                ),
                "incomplete" => count($incomplete),
            ];
            if ($apply && $snapshots !== []) {
                $this->engine->record("retention", null, [
                    "action" => "retention",
                    "reason" => trim((string) $reason),
                    "at" => $this->format($now),
                    "bundles" => $remove,
                    "incomplete" => $incomplete,
                ], $budget);
                foreach (array_chunk($snapshots, 100) as $chunk) {
                    $this->engine->forget($chunk, $budget);
                }
                $this->engine->prune($budget);
            }
            return $result;
        });
    }

    /** Repository-derived summary: no paths, no manifests, no secrets. */
    public function status(BackupBudget $budget): array
    {
        $state = $this->state($budget);
        $latest = null;
        $failed = null;
        $holds = 0;
        foreach ($state["bundles"] as $bundle) {
            $holds += $bundle["held"] ? 1 : 0;
            if ($bundle["complete"] !== null) {
                if ($latest === null || $bundle["time"] > $latest["time"]) {
                    $latest = $bundle;
                }
            } elseif ($failed === null || $bundle["time"] > $failed) {
                $failed = $bundle["time"];
            }
        }
        $mode = null;
        if ($latest !== null) {
            $mode = $this->engine->read($latest["complete"], $budget)->mode();
        }
        return [
            "complete_bundles" => count(array_filter(
                $state["bundles"],
                static fn(array $b): bool => $b["complete"] !== null,
            )),
            "last_completed_at" => $latest === null ? null : $this->format($latest["time"]),
            "last_completed_mode" => $mode,
            "last_incomplete_at" => $failed === null || ($latest !== null && $failed < $latest["time"])
                ? null
                : $this->format($failed),
            "holds" => $holds,
        ];
    }

    private function mark(string $action, string $snapshot, string $reason, BackupBudget $budget): array
    {
        BackupManifest::snapshot($snapshot);
        self::reason($reason);
        return $this->files->exclusively(function () use ($action, $snapshot, $reason, $budget): array {
            $state = $this->state($budget);
            foreach ($state["bundles"] as $id => $bundle) {
                if ($bundle["complete"] === $snapshot) {
                    if ($bundle["held"] === ($action === "hold")) {
                        return ["status" => $action === "hold" ? "held" : "released", "bundle" => $id];
                    }
                    $this->engine->record($action, $id, [
                        "action" => $action,
                        "reason" => trim($reason),
                        "at" => $this->format(new DateTimeImmutable("now", new DateTimeZone("UTC"))),
                    ], $budget);
                    return ["status" => $action === "hold" ? "held" : "released", "bundle" => $id];
                }
            }
            throw new RuntimeException("Use the full reference of a completed bundle.");
        });
    }

    /**
     * @return array{bundles:array<string,array{time:DateTimeImmutable,complete:?string,parts:list<string>,
     *     records:list<string>,held:bool}>}
     */
    private function state(BackupBudget $budget): array
    {
        $bundles = [];
        $marks = [];
        foreach ($this->engine->catalog($budget) as $snapshot) {
            $bundle = null;
            $part = null;
            foreach ($snapshot["tags"] as $tag) {
                if (str_starts_with($tag, "bundle:")) {
                    $bundle = substr($tag, 7);
                } elseif (str_starts_with($tag, "part:")) {
                    $part = substr($tag, 5);
                }
            }
            if ($bundle === null || $part === null) {
                continue;
            }
            $time = self::instant($snapshot["time"]);
            if (in_array($part, ["hold", "release"], true)) {
                $marks[$bundle][] = [$time, $part, $snapshot["id"]];
                continue;
            }
            if (!in_array($part, ["database", "files", "complete"], true)) {
                continue;
            }
            $bundles[$bundle] ??= ["time" => $time, "complete" => null, "parts" => [], "records" => [],
                "held" => false];
            $bundles[$bundle]["parts"][] = $snapshot["id"];
            if ($part === "complete") {
                if ($bundles[$bundle]["complete"] !== null) {
                    throw new RuntimeException("A bundle has more than one completed manifest.");
                }
                $bundles[$bundle]["complete"] = $snapshot["id"];
                $bundles[$bundle]["time"] = $time;
            } elseif ($bundles[$bundle]["complete"] === null && $time > $bundles[$bundle]["time"]) {
                $bundles[$bundle]["time"] = $time;
            }
        }
        foreach ($marks as $bundle => $list) {
            if (!isset($bundles[$bundle])) {
                continue;
            }
            usort($list, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
            $bundles[$bundle]["held"] = end($list)[1] === "hold";
            $bundles[$bundle]["records"] = array_column($list, 2);
        }
        return ["bundles" => $bundles];
    }

    public static function instant(string $time): DateTimeImmutable
    {
        $normalized = preg_replace_callback(
            '/\.(\d+)/',
            static fn(array $m): string => "." . substr(str_pad($m[1], 6, "0"), 0, 6),
            $time,
            1,
        );
        $value = DateTimeImmutable::createFromFormat("Y-m-d\TH:i:s.uP", (string) $normalized)
        ?: DateTimeImmutable::createFromFormat("Y-m-d\TH:i:sP", $time);
        if ($value === false) {
            throw new RuntimeException("Unexpected backup snapshot time.");
        }
        return $value->setTimezone(new DateTimeZone("UTC"));
    }

    private function format(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone("UTC"))->format("Y-m-d\TH:i:s\Z");
    }

    private static function reason(?string $reason): void
    {
        $reason = trim((string) $reason);
        if ($reason === "" || mb_strlen($reason) > 500 || preg_match('/[\x00-\x1f\x7f]/', $reason) === 1) {
            throw new \InvalidArgumentException("Give a reason of up to 500 characters.");
        }
    }
}
