<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Payments\Service\SettlementLedger;
use Domain\Payments\Service\SettlementPaymentSource;
use Domain\Payments\Service\SettlementService;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlSettlementRepository;

final class SettlementFixture
{
    public PaymentGatewayFixture $g;
    public FictionalSettlementGateway $provider;
    public SettlementService $service;
    public EntityId $expense;
    public EntityId $bank;
    public EntityId $account;
    public EntityId $payment;
    public array $source;

    public function __construct(?\SisFixture $fixture = null)
    {
        require_once __DIR__ . "/PaymentGatewayFixture.php";
        require_once __DIR__ . "/FictionalSettlementGateway.php";
        $g = $this->g = new PaymentGatewayFixture(fixture: $fixture);
        $s = $g->sis;
        foreach (
            [
                SettlementService::MANAGE,
                "sis:finance:ledger",
                "sis:finance:read",
            ] as $name
        ) {
            $p = $s->sql->one("sis_access_permissions", ["name" => $name]);
            $g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($p["id"]),
                true,
            );
        }
        $this->expense = $g->ledger->addAccount(
            "COST",
            "Fictional processing expense",
            "USD",
            "expense",
        );
        $this->bank = $g->ledger->addAccount(
            "BANK",
            "Fictional bank asset",
            "USD",
            "asset",
        );
        [$this->account, $checkout] = $g->charged();
        $this->payment = EntityId::generate();
        $checkout->checkout($this->payment, $this->account);
        $g->campus->worker($g->gateway)->run();
        $this->provider = new FictionalSettlementGateway();
        $this->source = [
            "provider" => "stripe",
            "merchant" => "acct_fictional",
            "live" => false,
            "transaction_id" => "txn_fictional",
            "source_id" => "ch_fictional",
            "kind" => "payment_fee",
            "currency" => "USD",
            "gross_minor" => 12345,
            "fee_minor" => 345,
            "net_minor" => 12000,
            "created_on" => "2026-08-10",
            "available_on" => "2026-08-12",
            "payment_id" => $this->payment->value,
            "intent" => "pi_test_" . $this->payment->value,
            "payout_id" => null,
            "payout_minor" => 0,
        ];
        $this->provider->items[] = $this->source;
        $this->service = $this->make();
    }
    public function make(
        ?\Domain\Audit\Repository\AuditTrail $audit = null,
    ): SettlementService {
        $g = $this->g;
        $s = $g->sis;
        return new SettlementService(
            new SettlementLedger(
                new SqlSettlementRepository($s->sql),
                \EventStoreFixture::history($s->connection->queryBuilder()),
            ),
            new SettlementPaymentSource(
                $g->campus->payments,
                $s->accounts,
                $s->feeLedger(),
                $g->configuration,
            ),
            $g->configuration,
            $this->provider,
            $g->policy,
            $s->journalRepository(),
            $s->ledgerControl(),
            $s->financialCommands(),
            $s->access,
            $g->roles,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $g->campus->cipher,
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
    }
    public function input(): array
    {
        return [
            "asset_id" => $this->g->bank->value,
            "expense_id" => $this->expense->value,
            "bank_id" => $this->bank->value,
            "posted_on" => "2026-08-10",
            "bank_reference" => "FICTIONAL.BANK.001",
            "unrecorded" => true,
        ];
    }
    public function review(): array
    {
        $r = $this->service->inspect(
            $this->g->connection,
            "transaction",
            "txn_fictional",
        );
        return $this->service->review(
            $r["source_token"],
            $this->input(),
            "Fictional verified provider processing cost.",
        );
    }
    public function sorted(array $items): array
    {
        ksort($items);
        return $items;
    }
    public function lines(string $id): array
    {
        $j = $this->g->sis
            ->journalRepository()
            ->get(new \Domain\Finance\ValueObject\JournalId($id));
        $lines = [];
        foreach ($j->lines() as $line) {
            $lines[$line->accountId->value] = $line->amount->minor;
        }
        ksort($lines);
        return $lines;
    }
}
