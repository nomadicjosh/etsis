<?php

declare(strict_types=1);

namespace Infrastructure\Import;

use Domain\Access\Repository\AccessRepository;
use Domain\Import\Service\PreparedImportBatchProcessor;
use Domain\Import\ValueObject\ImportPlanFingerprint;
use Domain\Payments\Service\GatewayConfiguration;
use Domain\Payments\Service\GatewayPolicy;
use Domain\Payments\Service\ProcessorStatementGateway;
use Domain\Payments\Service\ProcessorStatementStore;
use Domain\Payments\Service\SettlementService;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\LoginAccountStateReader;

use function Codefy\Framework\Helpers\trans;

/** Each invocation retrieves one page outside locks, then atomically accepts its fenced checkpoint. */
final readonly class ProcessorStatementImport implements PreparedImportBatchProcessor
{
    public function __construct(
        private ProcessorStatementStore $store,
        private GatewayConfiguration $configuration,
        private GatewayPolicy $policy,
        private ProcessorStatementGateway $provider,
        private AccessRepository $roles,
        private LoginAccountStateReader $accounts,
    ) {
    }

    public function supports(string $target): bool
    {
        return $target === ProcessorStatementStore::TARGET;
    }

    public function authorize(EntityId $actor, string $target): void
    {
        if (!$this->supports($target)) {
            throw new ConcurrentModificationException();
        }
        $access = new ImportCommandAccess(
            $actor,
            $this->roles,
            $this->accounts,
        );
        foreach (
            [
                "sis:import:manage",
                SettlementService::MANAGE,
                "sis:finance:read",
                "sis:finance:ledger",
            ] as $duty
        ) {
            $access->requirePermission($duty);
        }
    }

    private function connection(array $p): array
    {
        $row = $this->configuration->records->connection(
            new EntityId($p["connection_id"]),
        );
        if (
            $row === null ||
            (int) $row["version"] !== $p["connection_version"]
        ) {
            throw new ConcurrentModificationException();
        }
        $c = $this->configuration->connection($row);
        if (
            $c["provider"] !== "stripe" ||
            (!$c["live"] && !$this->policy->allowTest())
        ) {
            throw new ConcurrentModificationException();
        }
        return $c;
    }

    public function prepare(
        string $target,
        array $request,
        EntityId $actor,
    ): ?array {
        $this->authorize($actor, $target);
        $p = $this->store->load(new EntityId($request["statement_id"]), $actor);
        if (!in_array($p["phase"], ["collecting", "checking"], true)) {
            throw new ConcurrentModificationException();
        }
        $page = $this->provider->page(
            $this->connection($p),
            $p["payout_id"],
            $p["cursor"],
        );
        $this->authorize($actor, $target);
        return ["version" => $p["version"], "page" => $page];
    }

    public function applyPrepared(
        string $target,
        array $request,
        array $expected,
        EntityId $actor,
        array $prepared,
    ): array {
        $this->authorize($actor, $target);
        if ($expected !== [ImportPlanFingerprint::of($request)]) {
            throw new ConcurrentModificationException();
        }
        $p = $this->store->load(new EntityId($request["statement_id"]), $actor);
        $this->connection($p);
        if ($prepared["version"] !== $p["version"]) {
            throw new ConcurrentModificationException();
        }
        $page = $prepared["page"];
        foreach (
            $p["binding"] + ["payout_id" => $p["payout_id"]] as $key => $value
        ) {
            if (($page["payout"][$key] ?? null) !== $value) {
                throw new ConcurrentModificationException();
            }
        }
        if ($p["payout"] !== null && $page["payout"] !== $p["payout"]) {
            throw new ConcurrentModificationException(
                trans("The provider payout changed during retrieval."),
            );
        }
        $p["payout"] = $page["payout"];
        $seen = array_fill_keys(
            array_column($p["rows"], "transaction_id"),
            true,
        );
        $chunk = [];
        foreach ($page["rows"] as $row) {
            if (
                isset($chunk[$row["transaction_id"]]) ||
                $row["transaction_id"] === $p["cursor"]
            ) {
                throw new ConcurrentModificationException(
                    trans("The provider returned a repeated cursor or entry."),
                );
            }
            $chunk[$row["transaction_id"]] = true;
            if ($p["phase"] === "collecting") {
                if (
                    isset($seen[$row["transaction_id"]]) ||
                    count($p["rows"]) >= 5000
                ) {
                    throw new ConcurrentModificationException(
                        trans(
                            "Use an automatic payout with at most 5,000 entries.",
                        ),
                    );
                }
                $p["rows"][] = $row;
                $seen[$row["transaction_id"]] = true;
                $p["net_minor"] += $row["net_minor"];
            } elseif (($p["rows"][$p["checked"]] ?? null) !== $row) {
                throw new ConcurrentModificationException(
                    trans(
                        "The provider inventory changed between retrieval passes.",
                    ),
                );
            } else {
                ++$p["checked"];
            }
        }
        if ($page["more"]) {
            if ($page["rows"] === []) {
                throw new ConcurrentModificationException();
            }
            $p["cursor"] = $page["rows"][count($page["rows"]) - 1]["transaction_id"];
        } elseif ($p["phase"] === "collecting") {
            if (
                $p["rows"] === [] ||
                $p["net_minor"] !== $p["payout"]["amount_minor"]
            ) {
                throw new ConcurrentModificationException(
                    trans("The inventory net does not equal the payout."),
                );
            }
            $p["phase"] = "checking";
            $p["cursor"] = null;
        } else {
            if ($p["checked"] !== count($p["rows"])) {
                throw new ConcurrentModificationException(
                    trans("The provider inventory is incomplete."),
                );
            }
            $p["phase"] = "complete";
            $p["cursor"] = null;
        }
        $saved = $this->store->save($p, $p["version"]);
        $this->authorize($actor, $target);
        $complete = $p["phase"] === "complete";
        return [
            "complete" => $complete,
            "checkpoint" => \Domain\Finance\ValueObject\LedgerSchema::hash(
                $saved,
            ),
            "counts" => [
                "imported" => $complete ? 1 : 0,
                "linked" => 0,
                "skipped" => 0,
                "omitted" => 0,
            ],
        ];
    }

    public function verifyPrepared(
        array $request,
        EntityId $actor,
        array $result,
    ): void {
        $this->authorize($actor, ProcessorStatementStore::TARGET);
        $p = $this->store->load(new EntityId($request["statement_id"]), $actor);
        $this->connection($p);
        if (
            \Domain\Finance\ValueObject\LedgerSchema::hash($p) !==
            $result["checkpoint"]
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function execute(
        string $target,
        array $request,
        array $expected,
        int $offset,
        int $limit,
        EntityId $actor,
    ): array {
        throw new \LogicException(
            "Remote statement retrieval requires preparation outside the transaction.",
        );
    }
}
