<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Scheduling\Exception\OnlineMeetingException;
use DateTimeImmutable;
use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Scheduling\Repository\OnlineMeetingRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Reasoned staff recovery; an ambiguous create is never automatically repeated. */
final readonly class OnlineMeetingReconciliation
{
    public function __construct(
        private OnlineMeetingRepository $repository,
        private OnlineMeetingData $data,
        private OnlineMeetingConnections $connections,
        private OnlineMeetingHosts $hosts,
        private OnlineMeetingSource $source,
        private OnlineMeetingPlanner $planner,
        private OnlineMeetingLocks $locks,
        private AccessRepository $permissions,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
    ) {
    }

    private function snapshot(EntityId $id): array
    {
        $row =
        $this->repository->find($id) ?? throw new OnlineMeetingException();
        return [$row, $this->data->open($row)];
    }

    private function check(
        array $r,
        array $d,
        string $action,
        string $reference,
        bool $attest,
    ): ?array {
        if ($action === "adopt") {
            if (
                !in_array(
                    $r["state"],
                    ["uncertain", "failed", "blocked", "provisioning", "ready"],
                    true,
                )
            ) {
                throw new ConcurrentModificationException();
            }
            $gateway = $this->connections->gateway(
                new EntityId($r["connection_id"]),
                $d["binding"]["host"]["account_hash"],
                false,
            );
            $remote =
            $gateway->meeting($reference) ??
            throw new OnlineMeetingException("missing");
            $plan = OnlineMeetingSource::plan(
                $d["source"],
                $d["binding"],
                new EntityId($r["id"]),
            );
            $lastAttempt = $d["attempts"][array_key_last($d["attempts"])] ?? null;
            $expectedReference = $lastAttempt["reference"] ?? null;
            if (
                !OnlineMeetingSource::matches($remote, $plan) ||
                ($expectedReference !== null && $expectedReference !== $remote["id"]) ||
                ($d["remote"] !== null &&
                    ($d["remote"]["id"] !== $remote["id"] ||
                        $d["remote"]["uuid"] !== $remote["uuid"] ||
                        ($d["remote"]["create_time"] ?? null) !==
                            ($remote["create_time"] ?? null)))
            ) {
                throw new OnlineMeetingException("mismatch");
            }
            return $remote;
        }
        if (
            !in_array($action, ["retry", "absent"], true) ||
            $d["remote"] !== null ||
            (count($d["attempts"]) >= 8 && $action === "retry") ||
            !in_array($r["state"], ["uncertain", "failed", "blocked"], true)
        ) {
            throw new ConcurrentModificationException();
        }
        if ($action === "absent" && $r["state"] !== "uncertain") {
            throw new ConcurrentModificationException();
        }
        if ($r["state"] === "uncertain") {
            if (!$attest) {
                throw new InvalidArgumentException(
                    trans(
                        "Check the provider account and confirm that no meeting was created.",
                    ),
                );
            }
            $last = $d["attempts"][array_key_last($d["attempts"])] ?? null;
            if ($last !== null && $last["reference"] !== null) {
                $gateway = $this->connections->gateway(
                    new EntityId($r["connection_id"]),
                    $d["binding"]["host"]["account_hash"],
                    false,
                );
                if ($gateway->meeting($last["reference"]) !== null) {
                    throw new InvalidArgumentException(
                        trans(
                            "A meeting exists. Reconcile that meeting instead of retrying.",
                        ),
                    );
                }
            }
        }
        if ($action === "absent") {
            return null;
        }
        if ($r["state"] === "uncertain") {
            throw new InvalidArgumentException(
                trans(
                    "Resolve the uncertain outcome before retrying creation.",
                ),
            );
        }
        [$booking, $occurrence, $source] = $this->source->read($r);
        if (
            !OnlineMeetingSource::active($booking, $occurrence) ||
            $source !== $d["source"] ||
            $r["desired"] !== "active" ||
            new DateTimeImmutable($source["ends_at"]) <=
                new DateTimeImmutable($this->planner->at())
        ) {
            throw new ConcurrentModificationException();
        }
        $policy = $this->repository->policy(new EntityId($r["section_id"]));
        $p = $policy === null ? null : $this->data->open($policy);
        if (
            $p === null ||
            !$p["enabled"] ||
            $p["connection_id"] !== $r["connection_id"] ||
            !$this->hosts->matches(
                new EntityId($source["faculty_user_id"]),
                new EntityId($r["connection_id"]),
                $d["binding"],
            )
        ) {
            throw new ConcurrentModificationException();
        }
        $this->connections->gateway(
            new EntityId($r["connection_id"]),
            $d["binding"]["host"]["account_hash"],
            true,
        );
        return null;
    }

    public function review(
        EntityId $id,
        int $version,
        string $action,
        string $reference,
        bool $attest,
        string $reason,
    ): array {
        $actor = $this->connections->authorize();
        if (
            trim($reason) === "" ||
            mb_strlen($reason) > 500 ||
            !mb_check_encoding($reason, "UTF-8") ||
            preg_match('/[\x00-\x1f\x7f]/', $reason) ||
            strlen($reference) > 1250
        ) {
            throw new InvalidArgumentException(
                trans("Provide a bounded reason and provider reference."),
            );
        }
        return $this->locks->exclusively($id, function () use (
            $id,
            $version,
            $action,
            $reference,
            $attest,
            $reason,
            $actor,
        ): array {
            [$r, $d] = $this->snapshot($id);
            if ((int) $r["version"] !== $version) {
                throw new ConcurrentModificationException();
            }
            $remote = $this->check($r, $d, $action, $reference, $attest);
            $proof = [
                "kind" => "meeting_resolution",
                "id" => $id->value,
                "version" => $version,
                "actor" => $actor->value,
                "operation" => EntityId::generate()->value,
                "action" => $action,
                "reference" => $reference,
                "attest" => $attest,
                "reason" => trim($reason),
                "remote" => $remote,
                "created_at" => new DateTimeImmutable(
                    $this->planner->at(),
                )->getTimestamp(),
            ];
            if (
                $this->connections->authorize()->value !== $actor->value ||
                $this->snapshot($id)[0] !== $r
            ) {
                throw new ConcurrentModificationException();
            }
            return [
                "action" => $action,
                "reference" => $remote["id"] ?? null,
                "reason" => trim($reason),
                "review_token" => $this->data->proof($proof),
            ];
        });
    }

    public function commit(
        EntityId $id,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->connections->authorize();
        $p = $this->data->unseal($token);
        if (
            ($p["kind"] ?? null) !== "meeting_resolution" ||
            ($p["id"] ?? null) !== $id->value ||
            ($p["actor"] ?? null) !== $actor->value ||
            !is_int($p["created_at"] ?? null)
        ) {
            throw new AccessDeniedException();
        }
        return $this->locks->exclusively($id, function () use (
            $id,
            $p,
            $actor,
        ): array {
            [$initial, $d] = $this->snapshot($id);
            if ($initial["operation_id"] === $p["operation"]) {
                return ["saved" => true];
            }
            $age =
                new DateTimeImmutable($this->planner->at())->getTimestamp() -
                $p["created_at"];
            if (
                $age < 0 ||
                $age >= 1200 ||
                (int) $initial["version"] !== $p["version"]
            ) {
                throw new ConcurrentModificationException();
            }
            // Repeat exact provider observation without holding a database transaction.
            $remote = $this->check(
                $initial,
                $d,
                $p["action"],
                $p["reference"],
                $p["attest"],
            );
            if ($remote !== $p["remote"]) {
                throw new ConcurrentModificationException();
            }
            return $this->transactions->run(function () use (
                $initial,
                $p,
                $remote,
                $id,
                $actor,
            ): array {
                $this->permissions->lock();
                [$booking, $occurrence, $source] = $this->source->read(
                    $initial,
                    true,
                );
                $this->repository->lock($id);
                [$r, $d] = $this->snapshot($id);
                if (
                    $r !== $initial ||
                    $this->connections->authorize()->value !== $actor->value
                ) {
                    throw new ConcurrentModificationException();
                }
                $removed =
                    $r["desired"] === "removed" ||
                    !OnlineMeetingSource::active($booking, $occurrence) ||
                    $source !== $d["source"];
                if ($p["action"] === "absent") {
                    $r["state"] = $removed ? "removed" : "failed";
                } elseif ($p["action"] === "retry") {
                    // All retry qualification is local here; the worker rechecks before sending.
                    if (
                        $removed ||
                        new DateTimeImmutable($source["ends_at"]) <=
                            new DateTimeImmutable($this->planner->at())
                    ) {
                        throw new ConcurrentModificationException();
                    }
                    $r["requested_by"] = $actor->value;
                    $r["state"] = "pending";
                } else {
                    $d["remote"] = $remote;
                    $r["state"] = $removed
                        ? "deleting"
                        : ($remote["pending"] ?? false
                            ? "provisioning"
                            : "ready");
                }
                $d["failure"] = null;
                $d["resolution"] = [
                    "actor" => $actor->value,
                    "reason" => $p["reason"],
                    "action" => $p["action"],
                    "attested_absent" => $p["attest"],
                    "at" => $this->planner->at(),
                ];
                if ($p["action"] !== "retry" && $d["attempts"] !== []) {
                    $d["attempts"][array_key_last($d["attempts"])][
                        "resolution"
                    ] = $d["resolution"];
                }
                $r["operation_id"] = $p["operation"];
                $r["lease_token"] = null;
                $r["version"] = $p["version"] + 1;
                $r["updated_at"] = $this->planner->at();
                $r["next_at"] =
                    $r["state"] === "ready"
                        ? $this->connections
                            ->removalAt(
                                new EntityId($r["connection_id"]),
                                $source["ends_at"],
                            )
                            ->format("Y-m-d\TH:i:s.u\Z")
                        : $this->planner->at();
                $r["protected_data"] = $this->data->seal($r, $d);
                $this->repository->save($r, $p["version"]);
                $this->audit->record($actor, "meeting.reconciled", $id);
                $this->connections->authorize();
                return ["saved" => true];
            });
        });
    }
}
