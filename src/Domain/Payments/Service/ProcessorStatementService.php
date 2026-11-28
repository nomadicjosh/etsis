<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Import\Repository\ImportQueueRepository;
use Domain\Import\Service\ImportQueueService;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Staff-owned working inventories. Current source matches are read anew on every page. */
final readonly class ProcessorStatementService
{
    public function __construct(
        private ProcessorStatementStore $store,
        private GatewayConfiguration $configuration,
        private GatewayPolicy $policy,
        private SettlementLedger $settlements,
        private ImportQueueService $imports,
        private ImportQueueRepository $queue,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    private function actor(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        foreach (
            [
                "sis:import:manage",
                SettlementService::MANAGE,
                "sis:finance:read",
                "sis:finance:ledger",
            ] as $duty
        ) {
            if (
                $this->access->requirePermission($duty)->value !==
                    $actor->value ||
                !$this->roles->allows($actor->value, $duty)
            ) {
                throw new AccessDeniedException();
            }
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    public function start(EntityId $connection, string $payout): array
    {
        $actor = $this->actor();
        SettlementSchema::providerId($payout, "po");
        return $this->transactions->run(function () use (
            $connection,
            $payout,
            $actor,
        ): array {
            $this->roles->lock();
            $this->actor($actor);
            $row = $this->configuration->records->connection($connection, true);
            $c = $row === null ? null : $this->configuration->connection($row);
            if (
                $c === null ||
                $c["provider"] !== "stripe" ||
                (!$c["live"] && !$this->policy->allowTest())
            ) {
                throw new AccessDeniedException();
            }
            $binding = array_intersect_key(
                $c,
                array_flip(["provider", "merchant", "live", "currency"]),
            );
            $existing = $this->store->records->page($actor);
            foreach ($existing as $item) {
                $working = $this->store->load(
                    new EntityId($item["id"]),
                    $actor,
                );
                if (
                    $working["binding"] === $binding &&
                    $working["payout_id"] === $payout
                ) {
                    $this->actor($actor);
                    return [
                        "id" => $working["id"],
                        "job" => $this->imports->status(
                            new EntityId($working["job_id"]),
                        ),
                    ];
                }
            }
            if (count($existing) >= 20) {
                throw new ConcurrentModificationException(
                    trans(
                        "Remove an earlier working statement before importing another.",
                    ),
                );
            }
            $id = EntityId::generate();
            $request = ["statement_id" => $id->value];
            $review = $this->imports->stage(
                ProcessorStatementStore::TARGET,
                $request,
                [
                    "ready" => true,
                    "review_token" => "server-statement-request",
                    "plan" => [$request],
                ],
            );
            $job = $this->imports->submit($review["review_token"]);
            $p = $this->store->save(
                [
                    "id" => $id->value,
                    "owner" => $actor->value,
                    "connection_id" => $connection->value,
                    "connection_version" => $c["version"],
                    "binding" => $binding,
                    "payout_id" => $payout,
                    "payout" => null,
                    "job_id" => $job["id"],
                    "phase" => "collecting",
                    "cursor" => null,
                    "checked" => 0,
                    "rows" => [],
                    "net_minor" => 0,
                    "created_on" => $this->clock->now()->format("Y-m-d"),
                ],
                0,
            );
            $this->audit->record($actor, "processor_statement.queued", $id);
            $this->actor($actor);
            if ($this->store->load($id, $actor) !== $p) {
                throw new ConcurrentModificationException();
            }
            return ["id" => $id->value, "job" => $job];
        });
    }

    public function directory(?EntityId $after = null): array
    {
        $actor = $this->actor();
        $rows = $this->store->records->page($actor, $after);
        $items = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            $p = $this->store->load(new EntityId($row["id"]), $actor);
            $items[] = $this->summary($p);
        }
        $this->actor($actor);
        return [
            "items" => $items,
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
        ];
    }

    private function summary(array $p): array
    {
        return array_intersect_key(
            $p,
            array_flip([
                "id",
                "version",
                "connection_id",
                "payout_id",
                "phase",
                "job_id",
                "net_minor",
                "created_on",
                "checked",
                "payout",
            ]),
        ) + ["row_count" => count($p["rows"])];
    }

    private function match(array $row, array $payout, bool $bank = false): array
    {
        if (
            !$bank &&
            ($row["converted"] ||
                !in_array(
                    $row["type"],
                    ["charge", "stripe_fee", "stripe_fx_fee", "tax_fee"],
                    true,
                ))
        ) {
            return ["state" => "unsupported", "id" => null];
        }
        $id = SettlementSchema::id(
            array_replace($payout, [
                "transaction_id" => $row["transaction_id"],
            ]),
        );
        $record = $this->settlements->load($id);
        if ($record === null) {
            return ["state" => "unmatched", "id" => null];
        }
        if ($record["definition"]["action"] !== "reconcile") {
            return ["state" => "offset", "id" => $id->value];
        }
        $s = $record["definition"]["source"];
        $same =
        $s["merchant"] === $payout["merchant"] &&
        $s["live"] === $payout["live"] &&
        $s["provider"] === "stripe";
        if ($bank) {
            $same =
            $same &&
            $s["kind"] === "payout" &&
            $s["payout_id"] === $payout["payout_id"] &&
            $s["payout_minor"] === $payout["amount_minor"] &&
            $s["currency"] === $payout["currency"];
        } else {
            foreach (
                [
                    "source_id",
                    "transaction_id",
                    "currency",
                    "gross_minor",
                    "fee_minor",
                    "net_minor",
                    "created_on",
                    "available_on",
                ] as $key
            ) {
                $same = $same && $s[$key] === $row[$key];
            }
            $same =
            $same &&
            $s["kind"] ===
            ($row["type"] === "charge"
            ? "payment_fee"
            : "provider_fee");
        }
        return ["state" => $same ? "matched" : "different", "id" => $id->value];
    }

    public function show(EntityId $id, int $offset = 0): array
    {
        $actor = $this->actor();
        if ($offset < 0 || $offset > 5000 || $offset % 20 !== 0) {
            throw new \InvalidArgumentException();
        }
        $p = $this->store->load($id, $actor);
        $rows = [];
        if ($p["phase"] === "complete") {
            foreach (array_slice($p["rows"], $offset, 20) as $row) {
                $rows[] = $row + ["match" => $this->match($row, $p["payout"])];
            }
        }
        $result = $this->summary($p) + [
            "items" => $rows,
            "next_offset" =>
                $p["phase"] === "complete" && count($p["rows"]) > $offset + 20
                    ? $offset + 20
                    : null,
            "bank_match" =>
                $p["phase"] === "complete"
                    ? $this->match(
                        ["transaction_id" => $p["payout"]["transaction_id"]],
                        $p["payout"],
                        true,
                    )
                    : null,
            "job" => $this->imports->status(new EntityId($p["job_id"])),
        ];
        $this->actor($actor);
        return $result;
    }

    public function remove(EntityId $id, int $version): array
    {
        $actor = $this->actor();
        $before = $this->store->load($id, $actor);
        return $this->transactions->run(function () use (
            $id,
            $version,
            $actor,
            $before,
        ): array {
            $this->roles->lock();
            // Queue before statement: the same lock order as the worker prevents late page resurrection.
            $this->queue->job(new EntityId($before["job_id"]));
            $p = $this->store->load($id, $actor);
            if ($p["version"] !== $version) {
                throw new ConcurrentModificationException();
            }
            $job = $this->imports->status(new EntityId($p["job_id"]));
            if (
                in_array($job["state"], ["review", "queued", "running"], true)
            ) {
                $this->imports->cancel(new EntityId($p["job_id"]));
            }
            $this->store->records->delete($id, $version);
            $this->audit->record($actor, "processor_statement.removed", $id);
            $this->actor($actor);
            if ($this->store->records->find($id) !== null) {
                throw new ConcurrentModificationException();
            }
            return ["removed" => true];
        });
    }
}
