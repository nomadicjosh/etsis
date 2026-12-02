<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\FederalExchangeLedger;
use Domain\Aid\ValueObject\FederalSubmission;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\Service\PersonSsnReader;
use Domain\Person\Service\PersonSsnService;
use Domain\Person\ValueObject\SocialSecurityNumber;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\Cod\PellCodProtocol;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlFederalExchangeRepository;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlPersonSsnRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class FederalOriginationFixture
{
    public PellAwardFixture $pell;
    public \SisFixture $sis;
    public FederalExchangeLedger $ledger;
    public PersonSsnService $ssns;
    public array $award;
    public EntityId $file;
    public string $document;

    public function __construct(bool $identity = true)
    {
        require_once __DIR__ . "/PellAwardFixture.php";
        $this->pell = new PellAwardFixture();
        $this->sis = $this->pell->f->sap->sap->aid->g->sis;
        $s = $this->sis;
        foreach (
            [
                "sis:aid:exchange:read",
                "sis:aid:exchange:submit",
                "sis:aid:exchange:resolve",
                PersonSsnService::READ,
                PersonSsnService::MANAGE,
                "sis:person:manage",
            ] as $duty
        ) {
            $this->grant($duty, true);
        }
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $this->ledger = new FederalExchangeLedger(
            new SqlFederalExchangeRepository($s->sql),
            $history,
        );
        $this->ssns = new PersonSsnService(
            new SqlPersonSsnRepository($s->sql),
            new SqlPersonProfileRepository($s->sql),
            new PersonProfileAccess(
                new SqlPersonAccountRepository(
                    $s->sql,
                    $s->admissions,
                    new RandomInstitutionalIdGenerator(),
                ),
                $s->admissions,
                $this->pell->f->sap->sap->aid->g->roles,
                $s->access,
            ),
            $this->pell->f->sap->sap->aid->g->roles,
            $s->access,
            $history,
            $s->dropCipher,
            new ReviewProof($s->dropCipher, $s->clock),
            $s->transactions,
            $s->audit,
            $s->clock,
        );
        $saved = $this->pell->save();
        $record = $this->pell->ledger->load(new EntityId($saved["id"]));
        $this->award = [
            "id" => $saved["id"],
            "student_id" => $record["definition"]["student_id"],
            "year" => 2026,
            "version" => 1,
            "event_id" => $saved["event_id"],
            "source_hash" => LedgerSchema::hash($record["definition"]),
        ];
        if ($identity) {
            $this->identity("000001234", 0);
        }
        $this->file = EntityId::generate();
        $this->document = $this->protocol()->documentId(
            $s->clock->now(),
            "11111111",
        );
    }

    public function grant(string $duty, bool $allowed): void
    {
        $id = new EntityId(
            $this->sis->sql->one("sis_access_permissions", ["name" => $duty])[
                "id"
            ],
        );
        $this->pell->f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $this->sis->access->actor,
            $id,
            $allowed,
        );
    }

    public function identity(?string $digits, int $version): void
    {
        $person = $this->sis->admissions->student(
            new EntityId($this->award["student_id"]),
        )->personId;
        $number = $digits === null ? null : new SocialSecurityNumber($digits);
        $r = $this->ssns->review(
            $person,
            $version,
            $number,
            "Fictional verified federal identity.",
        );
        $this->ssns->confirm(
            $person,
            new EntityId($r["operation_id"]),
            $version,
            $number,
            "Fictional verified federal identity.",
            $r["review_token"],
        );
    }

    public function protocol(?AuditTrail $audit = null): PellCodProtocol
    {
        $s = $this->sis;
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        return new PellCodProtocol(
            $this->pell->service,
            $this->pell->f->ledger,
            $this->pell->f->isirLedger,
            new PersonSsnReader(
                new SqlPersonSsnRepository($s->sql),
                $history,
                $s->dropCipher,
            ),
            $history,
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            $this->pell->f->sap->sap->aid->g->roles,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new \Infrastructure\Aid\Cod\PellCodDisbursement(
                $this->pell->service,
                $this->ledger,
                new \Domain\Aid\Service\PellDisbursementSources(
                    $s->accounts,
                    $s->ledgerControl(),
                    new \Domain\Aid\Service\PellCashPaymentLedger($history)
                ),
                $this->pell->institution,
                $this->pell->f->sap->sap->aid->g->roles,
                $s->access,
                $s->transactions,
                $audit ?? $s->audit,
                $s->clock
            ),
        );
    }

    public function facts(): array
    {
        return [
            "purpose" => "origination",
            "source_id" => $this->pell->caseId->value,
            "enrollment_date" => "2026-08-15",
            "student_eligibility_code" => "06",
            "atb_administrator" => null,
            "atb_test" => null,
            "atb_state" => null,
            "atb_completed_on" => null,
            "verification_status" => "",
            "reference" => "FICTIONAL.PRIVATE.ORIGINATION",
            "identity_qualified" => true,
            "address_qualified" => true,
            "origination_basis_qualified" => true,
            "new_award_qualified" => true,
            "qualified" => true,
        ];
    }

    public function build(): FederalSubmission
    {
        return $this->protocol()->build(
            $this->file,
            $this->document,
            $this->award,
            $this->facts(),
        );
    }

    public function action(?FederalSubmission $submission = null): array
    {
        $submission ??= $this->build();
        $record = $this->pell->ledger->load(new EntityId($this->award["id"]));
        return [
            "kind" => "prepare",
            "request" => [
                "student_id" => $this->award["student_id"],
                "person_id" => $record["definition"]["person_id"],
                "year" => 2026,
                "award" => array_intersect_key(
                    $this->award,
                    array_flip(["id", "version", "event_id", "source_hash"]),
                ),
                "institution" => $record["definition"]["institution"],
                "basis" => $submission->basis,
                "preview" => $submission->preview,
                "facts" => $this->facts(),
                "file" => $submission->file->metadata(),
                "wire" => $submission->file->bytes(),
                "prepared_on" => $this->sis->clock->now()->format("Y-m-d"),
            ],
        ];
    }
}
