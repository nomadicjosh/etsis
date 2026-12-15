<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\AidLedger;
use Domain\Aid\Service\AidService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAidRepository;

final class AidFixture
{
    public PaymentGatewayFixture $g;
    public AidService $service;
    public AidLedger $ledger;
    public EntityId $account;
    public EntityId $fund;
    public EntityId $publication;
    public EntityId $liability;
    public EntityId $staff;
    public EntityId $owner;
    public EntityId $student;
    public array $fundInput;
    public \Domain\Portal\Service\PortalPaymentService $checkout;

    public function __construct(?\SisFixture $fixture = null)
    {
        require_once __DIR__ . "/PaymentGatewayFixture.php";
        $this->g = $g = new PaymentGatewayFixture(fixture: $fixture);
        $s = $g->sis;
        $this->staff = $s->access->actor;
        foreach (
            [
                "sis:aid:read",
                "sis:aid:manage",
                "sis:aid:award",
                "sis:aid:disburse",
                "sis:finance:read",
                "sis:finance:post",
                "sis:finance:ledger",
                "sis:student:read",
            ] as $name
        ) {
            $p = $s->sql->one("sis_access_permissions", ["name" => $name]);
            $g->roles->assign(
                GrantKind::UserPermission,
                $this->staff,
                new EntityId($p["id"]),
                true,
            );
        }
        [$this->account, $this->checkout] = $g->charged();
        $account = $s->accounts->get(new AccountId($this->account->value));
        $this->student = $account->studentId();
        $student = $s->admissions->student($account->studentId());
        $this->owner = $s->admissions->person($student->personId)->ownerUserId;
        $this->ledger = new AidLedger(
            new SqlAidRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
        $this->liability = $g->ledger->addAccount(
            "AID",
            "Fictional institutional aid liability",
            "USD",
            "liability",
        );
        $this->service = $this->make();
        $this->fundInput = [
            "name" => "Fictional institutional grant",
            "currency" => "USD",
            "liability_id" => $this->liability->value,
            "verify_enrollment" => true,
            "active" => true,
        ];
        $r = $this->service->reviewFund(
            null,
            0,
            $this->fundInput,
            "Approve fictional institutional award mapping.",
        );
        $this->publication = new EntityId($r['operation_id']);
        $this->fund = new EntityId(
            $this->service->confirm($r["review_token"])["id"],
        );
    }

    public function make(?AuditTrail $audit = null): AidService
    {
        $s = $this->g->sis;
        return new AidService(
            $this->ledger,
            $s->accounts,
            $s->admissions,
            $s->registration,
            $s->ledgerControl(),
            $s->financialCommands(),
            $s->access,
            $this->g->roles,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $s->dropCipher,
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
    }

    public function input(int $minor = 3000): array
    {
        return [
            "title" => "Fictional fall institutional aid",
            "terms" => "Fictional non-repayable grant for term charges.",
            "deadline" => "2026-09-01",
            "available_on" => "2026-08-10",
            "lines" => [["fund_id" => $this->fund->value, "minor" => $minor]],
        ];
    }

    public function offer(int $minor = 3000): array
    {
        $this->asStaff();
        $r = $this->service->reviewOffer(
            $this->account,
            $this->input($minor),
            "Fictional assessed institutional eligibility.",
        );
        return $this->service->confirm($r["review_token"]);
    }

    public function accept(EntityId $id): array
    {
        $this->asOwner();
        $r = $this->service->reviewAction($id, 1, "accept", "", "owner");
        return $this->service->confirm($r["review_token"], "owner");
    }

    public function disbursement(EntityId $id): array
    {
        $this->asStaff();
        return $this->service->reviewAction(
            $id,
            2,
            "disburse",
            "Fictional funding and eligibility verified.",
            reference: "FICTIONAL.FUNDING.001",
            eligible: true,
        );
    }

    public function asStaff(): void
    {
        $this->g->sis->access->actor = $this->staff;
        $this->g->sis->access->staff = true;
    }

    public function asOwner(): void
    {
        $this->g->sis->access->actor = $this->owner;
        $this->g->sis->access->staff = false;
        $this->g->sis->access->grants = [];
    }
}
