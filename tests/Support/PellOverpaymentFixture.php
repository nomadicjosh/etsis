<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\PellOverpaymentLedger;
use Domain\Aid\Service\PellOverpaymentService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlPellOverpaymentRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class PellOverpaymentFixture
{
    public PellReconciliationFixture $g;
    public PellOverpaymentService $service;
    public PellOverpaymentLedger $ledger;
    public array $cases;

    public function __construct(array $amounts = [3000], int $returned = 0)
    {
        require_once __DIR__ . "/PellReconciliationFixture.php";
        $this->g = new PellReconciliationFixture();
        $f = $this->g->f;
        $s = $f->sap->sap->aid->g->sis;
        $this->cases = [$this->g->prior];
        if (count($amounts) === 2) {
            $this->cases[] = new EntityId($f->save(input: $this->g->current())["id"]);
        }
        $s->clock->time = new \DateTimeImmutable("2027-01-06T12:00:00Z");
        $this->update();
        $student = $f->sap->sap->aid->student;
        $list = $f->service->yearWorklist($student, 2026);
        $input = [
            "year" => 2026,
            "source_id" => $f->source->value,
            "anchor_id" => $list["anchor_id"],
            "inventory_hash" => $list["inventory_hash"],
            "reference" => "FICTIONAL.PRIVATE.COMPLETE.AWARD.YEAR",
            "complete_qualified" => true,
            "qualified" => true,
        ];
        $r = $f->service->reviewYear($student, $input, "Fictional coordinated financial zero.");
        $f->service->confirmYear(
            $student,
            $input,
            "Fictional coordinated financial zero.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
        foreach ($this->cases as $index => $id) {
            $payment = [
                "id" => EntityId::generate()->value,
                "kind" => "payment",
                "parent_id" => null,
                "occurred_on" => $index === 0 ? "2026-08-15" : "2027-01-05",
                "amount_minor" => $amounts[$index],
                "source_reference" => "FICTIONAL.PRIVATE.PAYMENT." . $id->value,
                "evidence_reference" => "FICTIONAL.PRIVATE.CASH",
                "cod_reference" => "FICTIONAL.PRIVATE.COD",
                "voided" => false,
                "void_reason" => null,
                "replaces_id" => null,
            ];
            $entries = [$payment];
            if ($returned > 0 && $index === 0) {
                $entries[] = array_replace($payment, [
                    "id" => EntityId::generate()->value,
                    "kind" => "return",
                    "parent_id" => $payment["id"],
                    "occurred_on" => "2027-01-06",
                    "amount_minor" => $returned,
                    "source_reference" => "FICTIONAL.PRIVATE.RETURN." . $id->value,
                ]);
            }
            $f->save($id, 2, [
                "kind" => "reconcile_pell",
                "entries" => $entries,
                "pending" => false,
                "pending_reference" => null,
                "reference" => "FICTIONAL.PRIVATE.COMPLETE.PERIOD",
                "qualified" => true,
            ]);
        }
        $this->ledger = new PellOverpaymentLedger(
            new SqlPellOverpaymentRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
        $this->service = $this->make();
    }

    public function update(int $number = 2): void
    {
        $source = IsirFixture::source($number);
        $source["sai"] = 14790;
        $source["pell"] = [
            "eligible" => "",
            "maximum" => "",
            "minimum" => "",
            "iasg" => "",
            "cfh" => "",
            "version" => "1",
        ];
        $this->g->f->isir->receive($source);
        $this->g->f->decide("reviewed", "reviewed");
    }

    public function make(?AuditTrail $audit = null): PellOverpaymentService
    {
        $f = $this->g->f;
        $s = $f->sap->sap->aid->g->sis;
        return new PellOverpaymentService(
            $this->ledger,
            $f->service,
            $f->sap->sap->aid->g->roles,
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
        );
    }

    public function input(): array
    {
        return [
            "kind" => "assess",
            "reference" => "FICTIONAL.PRIVATE.INITIAL.STUDENT.DATA.CORRECTION",
            "complete_qualified" => true,
            "initial_qualified" => true,
            "responsibility_qualified" => true,
            "qualified" => true,
        ];
    }

    public function save(int $version = 0, ?array $input = null): array
    {
        $input ??= $this->input();
        $student = $this->g->f->sap->sap->aid->student;
        $r = $this->service->review(
            $student,
            2026,
            $version,
            $input,
            "Fictional qualified annual assessment.",
        );
        return $this->service->confirm(
            $student,
            2026,
            $version,
            $input,
            "Fictional qualified annual assessment.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
    }
}
