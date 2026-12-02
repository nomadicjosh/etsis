<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\PellAwardLedger;
use Domain\Aid\Service\PellAwardService;
use Domain\Aid\Service\PellInstitutionPolicy;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\PellReview;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlPellAwardRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class PellAwardFixture
{
    public EligibilityFixture $f;
    public PellAwardService $service;
    public PellAwardLedger $ledger;
    public PellInstitutionPolicy $institution;
    public EntityId $caseId;
    public array $eligibilityInput;

    public function __construct()
    {
        require_once __DIR__ . "/EligibilityFixture.php";
        $this->f = new EligibilityFixture(
            pellFlags: [
                "eligible" => "Y",
                "maximum" => "1",
                "minimum" => "",
                "iasg" => "",
                "cfh" => "",
                "version" => "1",
            ],
        );
        $s = $this->f->sap->sap->aid->g->sis;
        foreach (
            [
                "sis:aid:read",
                "sis:aid:award",
                "sis:aid:costs:read",
                "sis:aid:costs:assign",
                "sis:finance:read",
            ] as $duty
        ) {
            $permission = $s->sql->one("sis_access_permissions", [
                "name" => $duty,
            ]);
            $this->f->sap->sap->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($permission["id"]),
                true,
            );
        }
        $input = $this->f->input();
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs["tuition"] = 900000;
        $costs["food"] = 50000;
        $input["pell_review"] = [
            "findings" => array_fill_keys(PellReview::CHECKS, [
                "status" => "satisfied",
                "reviewed_on" => "2026-12-21",
                "reference" => "FICTIONAL.PRIVATE.COD",
            ]),
            "leu_milli" => 0,
            "outcome" => "clear",
            "qualified" => true,
            "cost_review" => [
                "calendar" => "semester",
                "year_hours_milli" => 24000,
                "period_hours_milli" => 12000,
                "year_weeks" => 30,
                "period_weeks" => 15,
                "costs" => $costs,
                "reference" => "FICTIONAL.PRIVATE.ANNUAL",
                "qualified" => true,
                "scope" => "ordinary_at_least_half_time",
                "method" => "total_lesser_fraction",
            ],
            "scheduled_review" => ["qualified" => true],
            "term_review" => [
                "scope" => "traditional_formula_one",
                "term_role" => "spring",
                "fall_spring_weeks" => 30,
                "full_time_credits_milli" => 12000,
                "enrolled_credits_milli" => 12000,
                "evidence_on" => "2026-12-21",
                "reference" => "FICTIONAL.PRIVATE.TERM",
                "qualified" => true,
            ],
            "payment_review" => [
                "prior_reviews" => null,
                "scope" => "settled_constant_formula_one",
                "annual_limit_percent" => 100,
                "annual_used_units" => 0,
                "year_round_qualified" => false,
                "rounding" => "cents",
                "previous_periods" => 0,
                "previous_paid_minor" => 0,
                "current_paid_minor" => 0,
                "reference" => "FICTIONAL.PRIVATE.PAYMENTS",
                "policy_reference" => "FICTIONAL.PRIVATE.POLICY",
                "qualified" => true,
            ],
        ];
        $this->eligibilityInput = $input;
        $this->caseId = new EntityId($this->f->save(input: $input)["id"]);
        $this->institution = new class implements PellInstitutionPolicy {
            public array $settings = [
                "year" => 2026,
                "source_kind" => "School",
                "source_routing_id" => "11111111",
                "reporting_routing_id" => "11111111",
                "attended_routing_id" => "22222222",
                "enrollment_school_code" => "00111111",
                "participation_reference" => "FICTIONAL.PRIVATE.APPROVAL",
                "transport" => "saig",
                'publication' => ['id' => '01K7R0RPBZHV9PGY6NA4C6E1GW', 'version' => 1,
                    'event_id' => '01K7R0RPBZHV9PGY6NA4C6E1GX',
                    'source_hash' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'],
            ];
            public function forYear(int $year): array
            {
                return $this->settings;
            }
        };
        $this->ledger = new PellAwardLedger(
            new SqlPellAwardRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder()),
        );
        $this->service = $this->make();
    }

    public function make(?AuditTrail $audit = null): PellAwardService
    {
        $s = $this->f->sap->sap->aid->g->sis;
        return new PellAwardService(
            $this->ledger,
            new \Domain\Aid\Service\PellFederalFence(new \Domain\Aid\Service\FederalExchangeLedger(
                new \Infrastructure\Persistence\Repository\SqlFederalExchangeRepository($s->sql),
                \EventStoreFixture::history($s->connection->queryBuilder())
            )),
            $this->f->service,
            $this->institution,
            $this->f->sap->sap->aid->g->roles,
            $s->access,
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
        );
    }

    public function input(int $amount = 369750, int $sourceVersion = 1): array
    {
        return [
            "kind" => "authorize",
            "periods" => [
                [
                    "id" => $this->caseId->value,
                    "version" => $sourceVersion,
                    "amount_minor" => $amount,
                ],
            ],
            "reference" => "FICTIONAL.PRIVATE.AUTHORIZATION",
            "scope_qualified" => true,
            "funding_qualified" => true,
            "duplicate_qualified" => true,
            "qualified" => true,
        ];
    }

    public function save(int $version = 0, ?array $input = null): array
    {
        $input ??= $this->input();
        $student = $this->f->sap->sap->aid->student;
        $r = $this->service->review(
            $student,
            2026,
            $version,
            $input,
            "Fictional actual award authorization.",
        );
        return $this->service->confirm(
            $student,
            2026,
            $version,
            $input,
            "Fictional actual award authorization.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
    }
}
