<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Import\Service\ImportQueueService;
use Domain\Import\Service\ImportWorker;
use Domain\Payments\Service\ProcessorStatementGateway;
use Domain\Payments\Service\ProcessorStatementService;
use Domain\Payments\Service\ProcessorStatementStore;
use Domain\Payments\Service\SettlementLedger;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Import\ProcessorStatementImport;
use Infrastructure\Persistence\Repository\SqlImportQueueRepository;
use Infrastructure\Persistence\Repository\SqlProcessorStatementRepository;
use Infrastructure\Persistence\Repository\SqlSettlementRepository;
use Infrastructure\Security\SqlLoginAccountStateReader;

final class ProcessorStatementFixture
{
    public SettlementFixture $f;
    public ProcessorStatementStore $store;
    public SqlImportQueueRepository $queue;
    public ImportQueueService $imports;
    public ProcessorStatementService $service;
    public ImportWorker $worker;
    public ProcessorStatementGateway $provider;
    public array $rows;
    public int $calls = 0;
    public ?\Closure $during = null;

    public function __construct(int $count = 1, ?AuditTrail $audit = null, ?\SisFixture $fixture = null)
    {
        require_once __DIR__ . "/SettlementFixture.php";
        require_once __DIR__ . "/NoRemoteImports.php";
        $this->f = new SettlementFixture($fixture);
        $g = $this->f->g;
        $s = $g->sis;
        $s->sql->update(
            "users",
            [
                "token" => "fictional-command-token",
                "password" => "fictional-unused-password",
            ],
            ["user_id" => $s->access->actor->value],
        );
        $permission = $s->sql->one("sis_access_permissions", [
            "name" => "sis:import:manage",
        ]);
        $g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission["id"]),
            true,
        );
        $this->store = new ProcessorStatementStore(
            new SqlProcessorStatementRepository($s->sql),
            $s->dropCipher,
        );
        $this->queue = new SqlImportQueueRepository($s->sql);
        $this->imports = new ImportQueueService(
            $this->queue,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->dropCipher,
            $s->clock,
        );
        $this->service = new ProcessorStatementService(
            $this->store,
            $g->configuration,
            $g->policy,
            new SettlementLedger(
                new SqlSettlementRepository($s->sql),
                \EventStoreFixture::history($s->connection->queryBuilder()),
            ),
            $this->imports,
            $this->queue,
            $s->access,
            $g->roles,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
        );
        $base = array_intersect_key(
            $this->f->source,
            array_flip([
                "transaction_id",
                "source_id",
                "currency",
                "gross_minor",
                "fee_minor",
                "net_minor",
                "created_on",
                "available_on",
            ]),
        ) + ["type" => "charge", "converted" => false];
        $this->rows = [$base];
        for ($i = 1; $i < $count; ++$i) {
            $this->rows[] = array_replace($base, [
                "transaction_id" => "txn_fictional_" . $i,
            ]);
        }
        $fixture = $this;
        $provider = $this->provider = new class ($fixture) implements
            ProcessorStatementGateway
        {
            public function __construct(private ProcessorStatementFixture $f)
            {
            }
            public function page(
                array $connection,
                string $payout,
                ?string $after = null,
            ): array {
                if ($this->f->f->g->sis->sql->inTransaction()) {
                    throw new \LogicException(
                        "Provider I/O held a database transaction.",
                    );
                }
                ++$this->f->calls;
                ($this->f->during ?? static function (): void {
                })();
                $offset =
                $after === null
                ? 0
                : array_search(
                    $after,
                    array_column($this->f->rows, "transaction_id"),
                    true,
                ) + 1;
                return [
                    "payout" => [
                        "provider" => "stripe",
                        "merchant" => "acct_fictional",
                        "live" => false,
                        "payout_id" => $payout,
                        "transaction_id" => "txn_payout",
                        "currency" => "USD",
                        "amount_minor" => array_sum(
                            array_column($this->f->rows, "net_minor"),
                        ),
                    ],
                    "rows" => array_slice($this->f->rows, $offset, 50),
                    "more" => count($this->f->rows) > $offset + 50,
                ];
            }
        };
        $remote = new ProcessorStatementImport(
            $this->store,
            $g->configuration,
            $g->policy,
            $provider,
            $g->roles,
            new SqlLoginAccountStateReader($s->sql),
        );
        $this->worker = new ImportWorker(
            $this->queue,
            new NoRemoteImports(),
            $g->roles,
            $s->transactions,
            $audit ?? $s->audit,
            $s->dropCipher,
            $s->clock,
            $remote,
        );
    }

    public function start(): array
    {
        return $this->service->start($this->f->g->connection, "po_fictional");
    }

    public function complete(): void
    {
        for ($i = 0; $i < 202; ++$i) {
            $state = $this->worker->runOne();
            if ($state === "completed") {
                return;
            }
            if ($state !== "processed") {
                throw new \RuntimeException(
                    "Unexpected fictional worker outcome: " . $state,
                );
            }
        }
        throw new \RuntimeException("Fictional statement did not finish.");
    }
}
