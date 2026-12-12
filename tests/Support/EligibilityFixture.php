<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\EligibilityLedger;
use Domain\Aid\Service\EligibilityService;
use Domain\Aid\Service\EligibilitySources;
use Domain\Aid\Service\IsirAuthority;
use Domain\Aid\Service\IsirCoordination;
use Domain\Aid\Service\IsirLedger;
use Domain\Aid\Service\IsirService;
use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlEligibilityRepository;
use Infrastructure\Persistence\Repository\SqlIsirRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class EligibilityFixture
{
    public SapOutcomeFixture $sap;
    public EligibilityLedger $ledger;
    public EligibilityService $service;
    public IsirLedger $isirLedger;
    public IsirService $isir;
    public EntityId $source;
    public int $year;

    public function __construct(
        ?SapOutcomeFixture $prepared = null,
        ?array $pellFlags = null,
        int $year = 2026,
        ?\SisFixture $fixture = null,
    ) {
        require_once __DIR__ . "/SapOutcomeFixture.php";
        require_once __DIR__ . "/IsirFixture.php";
        $this->sap = $prepared ?? new SapOutcomeFixture(fixture: $fixture);
        $this->year = $year;
        $s = $this->sap->sap->aid->g->sis;
        $duties = [
            EligibilityService::READ,
            EligibilityService::DECIDE,
            IsirService::READ,
            IsirService::IMPORT,
            IsirService::REVIEW,
        ];
        foreach ($duties as $duty) {
            $p = $s->sql->one("sis_access_permissions", ["name" => $duty]);
            $this->sap->sap->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($p["id"]),
                true,
            );
        }
        $this->isirLedger = new IsirLedger(
            new SqlIsirRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
        $this->isir = new IsirService(
            $this->isirLedger,
            $s->admissions,
            new IsirAuthority($s->access, $this->sap->sap->aid->g->roles),
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new IsirCoordination($this->isirLedger),
        );
        $received = IsirFixture::source();
        $received['year'] = $year;
        if ($pellFlags !== null) {
            $received['pell'] = $pellFlags;
        }
        $this->source = IsirSchema::id($received);
        $this->isir->receive($received);
        $person = $s->admissions->person(
            $s->admissions->student($this->sap->sap->aid->student)->personId,
        );
        $this->decide("matched", $person->institutionalId->value);
        $this->decide("reviewed", "reviewed");
        if ($prepared === null) {
            $outcome = new EntityId(
                $this->sap->save(null, 0, $this->sap->decision())["id"],
            );
            $r = $this->sap->service->show($outcome);
            $this->sap->save($outcome, 1, [
                "kind" => "delivery",
                "notice_id" => $r["summary"]["notice_id"],
                "channel" => "email",
                "matches_notice" => true,
                "reference" => "FICTIONAL.PRIVATE.DELIVERY",
                "occurred_on" => "2026-12-21",
            ]);
        }
        $this->ledger = new EligibilityLedger(
            new SqlEligibilityRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
        $this->service = $this->make();
    }

    public function decide(string $action, string $choice): void
    {
        $v = $this->isirLedger->load($this->source)["version"];
        $r = $this->isir->review(
            $this->source,
            $v,
            $action,
            $choice,
            "Fictional source review.",
            $action === "matched",
        );
        $this->isir->confirm(
            $this->source,
            $v,
            $action,
            $choice,
            "Fictional source review.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
            $action === "matched",
        );
    }

    public function make(?AuditTrail $audit = null): EligibilityService
    {
        $s = $this->sap->sap->aid->g->sis;
        $students = new SqlStudentRecordRepository($s->sql);
        return new EligibilityService(
            $this->ledger,
            $this->sources(),
            $s->admissions,
            $students,
            $s->access,
            $this->sap->sap->aid->g->roles,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
        );
    }

    public function sources(): EligibilitySources
    {
        $s = $this->sap->sap->aid->g->sis;
        return new EligibilitySources(
            $this->isirLedger,
            new IsirCoordination($this->isirLedger),
            new SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger(),
            $this->sap->service,
            $s->clock,
            $this->ledger,
        );
    }

    public function input(): array
    {
        $findings = [];
        foreach (EligibilityRules::CHECKS as $code) {
            $findings[$code] = [
                "status" => "satisfied",
                "reviewed_on" => "2026-12-21",
                "reference" => "FICTIONAL.PRIVATE." . $code,
            ];
        }
        return [
            "kind" => "review",
            "year" => $this->year,
            "pursuit_id" => $this->sap->sap->pursuit->value,
            "period_id" => $this->sap->next->value,
            "source_id" => $this->source->value,
            "findings" => $findings,
            "outcome" => "clear",
            "owner_message" =>
                "General review completed. Contact aid staff about next steps.",
            "qualified" => true,
            "pell_review" => null,
            "remove_pell" => false,
            'remove_pell_costs' => false,
            'remove_scheduled' => false, 'remove_term_calculation' => false, 'remove_payment_review' => false,
            'remove_payment_reconciliation' => false,
        ];
    }

    public function save(
        ?EntityId $id = null,
        int $version = 0,
        ?array $input = null,
    ): array {
        $input ??= $this->input();
        $student = $this->sap->sap->aid->student;
        $r = $this->service->review(
            $id,
            $version,
            $student,
            $input,
            "Fictional qualified review.",
        );
        return $this->service->confirm(
            new EntityId($r["proposal"]["id"]),
            $version,
            $student,
            $input,
            "Fictional qualified review.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
    }
}
