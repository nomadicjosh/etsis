<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Scheduling\Exception\OnlineMeetingException;
use DateTimeImmutable;
use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Scheduling\Repository\OnlineMeetingRepository;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Throwable;

/** One provider operation per invocation. External calls never hold database transactions. */
final readonly class OnlineMeetingWorker
{
    public function __construct(
        private OnlineMeetingRepository $repository,
        private OnlineMeetingData $data,
        private OnlineMeetingConnections $connections,
        private OnlineMeetingHosts $hosts,
        private OnlineMeetingPlanner $planner,
        private OnlineMeetingSource $source,
        private OnlineMeetingLocks $locks,
        private AccessRepository $permissions,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
    ) {
    }
    private function write(array $row, array $d, array $changes): array
    {
        $version = (int) $row["version"];
        $row = array_replace($row, $changes, [
            "version" => $version + 1,
            "updated_at" => $this->planner->at(),
        ]);
        $row["protected_data"] = $this->data->seal($row, $d);
        $this->repository->save($row, $version);
        return $row;
    }
    private function allowed(array $row, array $d, bool $lock): array
    {
        [$booking, $occurrence, $source] = $this->source->read($row, $lock);
        if (
            $source !== $d["source"] ||
            !OnlineMeetingSource::active($booking, $occurrence) ||
            $row["desired"] !== "active" ||
            new DateTimeImmutable($source["ends_at"]) <=
                new DateTimeImmutable($this->planner->at())
        ) {
            throw new OnlineMeetingException("source");
        }
        if (
            !$this->permissions->allows(
                $row["requested_by"],
                "sis:scheduling:manage",
            )
        ) {
            throw new OnlineMeetingException("authority");
        }
        $policy = $this->repository->policy(new EntityId($row["section_id"]));
        $p = $policy === null ? null : $this->data->open($policy);
        if (
            $p === null ||
            !$p["enabled"] ||
            $p["connection_id"] !== $row["connection_id"] ||
            !$this->hosts->matches(
                new EntityId($source["faculty_user_id"]),
                new EntityId($row["connection_id"]),
                $d["binding"],
            )
        ) {
            throw new OnlineMeetingException("configuration");
        }
        [, $connection] = $this->connections->private(
            new EntityId($row["connection_id"]),
            $lock,
        );
        if (
            !$connection["enabled"] ||
            $connection["account_hash"] !==
                $d["binding"]["host"]["account_hash"]
        ) {
            throw new OnlineMeetingException("configuration");
        }
        return $source;
    }
    private function claim(EntityId $id): ?array
    {
        return $this->transactions->run(function () use ($id): ?array {
            $initial =
                $this->repository->find($id) ??
                throw new OnlineMeetingException();
            $this->data->open($initial);
            [$booking, $occurrence, $source] = $this->source->read(
                $initial,
                true,
            );
            $this->repository->lock($id);
            $r = $this->repository->find($id);
            $d = $this->data->open($r);
            if ($r["next_at"] > $this->planner->at()) {
                return null;
            }
            if ($r["state"] === "creating") {
                $d["failure"] = "interrupted";
                $this->write($r, $d, [
                    "state" => "uncertain",
                    "lease_token" => null,
                ]);
                return null;
            }
            if ($r["state"] === "checking") {
                $this->write($r, $d, [
                    "state" => "pending",
                    "lease_token" => null,
                    "next_at" => $this->planner->at(),
                ]);
                return null;
            }
            $expired =
                $this->connections->removalAt(
                    new EntityId($r["connection_id"]),
                    $d["source"]["ends_at"],
                ) <= new DateTimeImmutable($this->planner->at());
            $remove =
                $r["desired"] === "removed" ||
                !OnlineMeetingSource::active($booking, $occurrence) ||
                $expired;
            if ($remove) {
                if ($d["remote"] === null) {
                    $this->write($r, $d, [
                        "state" => "removed",
                        "desired" => "removed",
                        "lease_token" => null,
                    ]);
                    return null;
                }
                $r = $this->write($r, $d, [
                    "state" => "deleting",
                    "desired" => "removed",
                ]);
                return ["row" => $r, "data" => $d, "action" => "remove"];
            }
            if ($r["state"] === "provisioning") {
                return ["row" => $r, "data" => $d, "action" => "observe"];
            }
            if ($r["state"] !== "pending") {
                return null;
            }
            $preparation = $d["binding"]["preparation_minutes"] ?? 0;
            if ($preparation > 0) {
                $due = new DateTimeImmutable($source["starts_at"])->modify(
                    "-" . $preparation . " minutes",
                );
                if ($due > new DateTimeImmutable($this->planner->at())) {
                    $this->write($r, $d, [
                        "next_at" => $due->format("Y-m-d\TH:i:s.u\Z"),
                    ]);
                    return null;
                }
            }
            try {
                $this->allowed($r, $d, false);
                if (count($d["attempts"]) >= 8) {
                    throw new OnlineMeetingException("limit");
                }
                $nonce = EntityId::generate()->value;
                $plan = OnlineMeetingSource::plan(
                    $source,
                    $d["binding"],
                    $id,
                    $nonce,
                );
                $r = $this->write($r, $d, [
                    "state" => "checking",
                    "lease_token" => $nonce,
                    "next_at" => $this->planner->at("+2 minutes"),
                ]);
                return [
                    "row" => $r,
                    "data" => $d,
                    "plan" => $plan,
                    "action" => "create",
                ];
            } catch (OnlineMeetingException $error) {
                $d["failure"] = $error->outcome;
                $this->write($r, $d, [
                    "state" => "blocked",
                    "lease_token" => null,
                ]);
                return null;
            }
        });
    }
    private function sending(
        array $context,
        OnlineMeetingGateway $gateway,
    ): ?array {
        return $this->transactions->run(function () use (
            $context,
            $gateway,
        ): ?array {
            $this->permissions->lock();
            $id = new EntityId($context["row"]["id"]);
            $initial = $this->repository->find($id);
            $this->data->open($initial);
            $this->source->read($initial, true);
            $this->repository->lock($id);
            $r = $this->repository->find($id);
            $d = $this->data->open($r);
            if (
                $r["state"] !== "checking" ||
                $r["lease_token"] !== $context["row"]["lease_token"]
            ) {
                return null;
            }
            try {
                $this->allowed($r, $d, true);
            } catch (OnlineMeetingException $error) {
                $d["failure"] = $error->outcome;
                $this->write($r, $d, [
                    "state" =>
                        $r["desired"] === "removed" ? "removed" : "blocked",
                    "lease_token" => null,
                ]);
                return null;
            }
            $d["attempts"][] = [
                "id" => $r["lease_token"],
                "actor" => $r["requested_by"],
                "at" => $this->planner->at(),
                "outcome" => "sending",
                "reference" => $gateway->reference($context["plan"]),
            ];
            $this->audit->record(
                new EntityId($r["requested_by"]),
                "meeting.creation_started",
                $id,
            );
            $r = $this->write($r, $d, ["state" => "creating"]);
            return array_replace($context, ["row" => $r, "data" => $d]);
        });
    }
    private function result(
        array $context,
        ?array $remote,
        ?string $failure,
    ): void {
        $this->transactions->run(function () use (
            $context,
            $remote,
            $failure,
        ): void {
            $id = new EntityId($context["row"]["id"]);
            $initial = $this->repository->find($id);
            $this->data->open($initial);
            [$booking, $occurrence, $source] = $this->source->read(
                $initial,
                true,
            );
            $this->repository->lock($id);
            $r = $this->repository->find($id);
            $d = $this->data->open($r);
            if (
                $context["action"] === "create" &&
                $r["lease_token"] !== $context["row"]["lease_token"]
            ) {
                throw new OnlineMeetingException();
            }
            if ($context["action"] === "remove") {
                if ($failure !== null) {
                    $d["failure"] = "removal_pending";
                    $this->write($r, $d, [
                        "state" => "deleting",
                        "next_at" => $this->planner->at("+5 minutes"),
                    ]);
                    return;
                }
                $d["failure"] = null;
                $d["remote"]["join_url"] = null;
                $this->audit->record(
                    new EntityId($r["requested_by"]),
                    "meeting.removal_confirmed",
                    $id,
                );
                $this->write($r, $d, [
                    "state" => "removed",
                    "desired" => "removed",
                    "lease_token" => null,
                ]);
                return;
            }
            if ($failure !== null) {
                $d["failure"] = $failure;
                if (
                    $context["action"] === "create" &&
                    $context["row"]["state"] === "checking" &&
                    $r["desired"] === "removed"
                ) {
                    $this->write($r, $d, [
                        "state" => "removed",
                        "lease_token" => null,
                    ]);
                    return;
                }
                $state =
                    $context["action"] === "create" && $failure === "uncertain"
                        ? "uncertain"
                        : "failed";
                if ($d["attempts"] !== []) {
                    $d["attempts"][array_key_last($d["attempts"])][
                        "outcome"
                    ] = $failure;
                }
                $this->write($r, $d, [
                    "state" => $state,
                    "lease_token" => null,
                    "next_at" => $this->connections
                        ->removalAt(
                            new EntityId($r["connection_id"]),
                            $d["source"]["ends_at"],
                        )
                        ->format("Y-m-d\TH:i:s.u\Z"),
                ]);
                return;
            }
            if (
                $remote === null ||
                !OnlineMeetingSource::matches($remote, $context["plan"])
            ) {
                throw new OnlineMeetingException();
            }
            $d["remote"] = $remote;
            $d["failure"] = null;
            if ($d["attempts"] !== []) {
                $a = array_key_last($d["attempts"]);
                $d["attempts"][$a]["outcome"] = "observed";
                $d["attempts"][$a]["reference"] = $remote["id"];
                $d["attempts"][$a]["uuid"] = $remote["uuid"];
            }
            $remove =
                $r["desired"] === "removed" ||
                !OnlineMeetingSource::active($booking, $occurrence) ||
                $source !== $d["source"];
            $state = $remove
                ? "deleting"
                : ($remote["pending"] ?? false
                    ? "provisioning"
                    : "ready");
            $next =
                $state === "ready"
                    ? $this->connections
                        ->removalAt(
                            new EntityId($r["connection_id"]),
                            $source["ends_at"],
                        )
                        ->format("Y-m-d\TH:i:s.u\Z")
                    : $this->planner->at(
                        $state === "deleting" ? "" : "+1 minute",
                    );
            $this->audit->record(
                new EntityId($r["requested_by"]),
                "meeting.provider_observed",
                $id,
            );
            $this->write($r, $d, [
                "state" => $state,
                "next_at" => $next,
                "lease_token" => null,
                "desired" => $remove ? "removed" : "active",
            ]);
        });
    }
    private function step(EntityId $id): void
    {
        $context = $this->claim($id);
        if ($context === null) {
            return;
        }
        $r = $context["row"];
        $d = $context["data"];
        $failure = null;
        $remote = null;
        try {
            $gateway = $this->connections->gateway(
                new EntityId($r["connection_id"]),
                $d["binding"]["host"]["account_hash"],
                $context["action"] === "create",
            );
            if ($context["action"] === "remove") {
                $gateway->remove($d["remote"]);
            } elseif ($context["action"] === "observe") {
                $context["plan"] = OnlineMeetingSource::plan(
                    $d["source"],
                    $d["binding"],
                    $id,
                );
                $remote =
                $gateway->meeting($d["remote"]["id"]) ??
                throw new OnlineMeetingException("missing");
                if (
                    $remote["id"] !== $d["remote"]["id"] ||
                    $remote["uuid"] !== $d["remote"]["uuid"]
                ) {
                    throw new OnlineMeetingException("mismatch");
                }
            } else {
                $host = $gateway->host($d["binding"]["host"]["id"]);
                if (
                    $host["id"] !== $d["binding"]["host"]["id"] ||
                    $host["account_hash"] !==
                        $d["binding"]["host"]["account_hash"]
                ) {
                    throw new OnlineMeetingException();
                }
                $context["plan"] = $this->alternates(
                    $context["plan"],
                    $gateway,
                    $d["binding"]["host"]["account_hash"],
                );
                $context = $this->sending($context, $gateway);
                if ($context === null) {
                    return;
                }
                $remote = $gateway->create($context["plan"]);
                if (!OnlineMeetingSource::matches($remote, $context["plan"])) {
                    throw new OnlineMeetingException("uncertain");
                }
            }
        } catch (OnlineMeetingException $error) {
            $failure = $error->outcome;
        } catch (Throwable) {
            $failure =
            $context["action"] === "create" &&
            $context["row"]["state"] === "creating"
            ? "uncertain"
            : "unavailable";
        }
        // A preflight failure never sent a create request and can be deliberately retried.
        if (
            $context["action"] === "create" &&
            $context["row"]["state"] === "checking"
        ) {
            $failure = "unavailable";
        }
        $this->result($context, $remote, $failure);
    }
    /** Alternative hosts that no longer qualify are left out, so they never block the class meeting itself. */
    private function alternates(
        array $plan,
        OnlineMeetingGateway $gateway,
        string $account,
    ): array {
        if (!isset($plan["alternative_hosts"])) {
            return $plan;
        }
        $kept = [];
        foreach ($plan["alternative_hosts"] as $id) {
            try {
                $host = $gateway->host($id);
            } catch (Throwable) {
                continue;
            }
            if ($host["id"] === $id && $host["account_hash"] === $account) {
                $kept[] = $id;
            }
        }
        unset($plan["alternative_hosts"]);
        return $kept === [] ? $plan : $plan + ["alternative_hosts" => $kept];
    }
    public function run(): array
    {
        $r = ["examined" => 0, "processed" => 0, "pending" => 0];
        foreach ($this->repository->candidates($this->planner->at()) as $row) {
            $r["examined"]++;
            try {
                $this->locks->exclusively(
                    new EntityId($row["id"]),
                    fn() => $this->step(new EntityId($row["id"])),
                );
                $r["processed"]++;
                break;
            } catch (Throwable) {
                $r["pending"]++;
            }
        }
        return $r;
    }
    public function __debugInfo(): array
    {
        return ["worker" => "[private online meeting worker]"];
    }
}
