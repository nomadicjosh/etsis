<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use Brick\Math\BigRational;
use DateTimeImmutable;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\Service\EligibilityLedger;
use Domain\Aid\Service\EligibilitySources;
use Domain\Aid\Service\IsirLedger;
use Domain\Aid\Service\PellAwardService;
use Domain\Aid\Service\PellFederalProtocol;
use Domain\Aid\ValueObject\FederalResponse;
use Domain\Aid\ValueObject\FederalExchangeRules;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\FederalSubmission;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Person\Service\PersonSsnReader;
use Domain\Person\Service\PersonSsnService;
use Domain\Person\ValueObject\PersonSsnId;
use Domain\Person\ValueObject\SocialSecurityNumber;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Only the restricted federal boundary reads full identity; general award and owner views retain no wire data. */
final readonly class PellCodProtocol implements PellFederalProtocol
{
    public function __construct(
        private PellAwardService $awards,
        private EligibilityLedger $eligibility,
        private IsirLedger $isir,
        private PersonSsnReader $ssns,
        private HistoricalEventStore $history,
        private AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private AccessRepository $roles,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private PellCodDisbursement $disbursements,
    ) {
    }

    public function documentId(
        DateTimeImmutable $instant,
        string $routing,
    ): string {
        return CodDocumentId::fromInstant($instant, $routing)->value;
    }

    private function authority(): EntityId
    {
        $actor = $this->access->requirePermission("sis:aid:exchange:submit");
        foreach (
            [
                "sis:aid:exchange:read",
                "sis:aid:exchange:submit",
                PersonSsnService::READ,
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
        return $actor;
    }

    /** @param array{id: string, student_id: string, year: int, version: int, event_id: string,
        source_hash: string} $award */
    public function build(
        EntityId $file,
        string $documentId,
        #[\SensitiveParameter] array $award,
        #[\SensitiveParameter] array $facts,
        bool $retained = false,
    ): FederalSubmission {
        if (($facts['purpose'] ?? null) === 'disbursement') {
            return $this->disbursements->build($file, $documentId, $award, $facts, $retained);
        }
        return $this->transactions->run(function () use (
            $file,
            $documentId,
            $award,
            $facts,
            $retained,
        ): FederalSubmission {
            $this->roles->lock();
            $actor = $this->authority();
            LedgerSchema::keys($award, [
                "id",
                "student_id",
                "year",
                "version",
                "event_id",
                "source_hash",
            ]);
            $student = new EntityId($award["student_id"]);
            $personId = $this->people->student($student)->personId;
            $this->people->lockPerson($personId);
            $this->students->lock($student);
            $result = $this->capture($file, $documentId, $award, $facts, $retained);
            $this->audit->record(
                $actor,
                "federal_exchange.identity_read",
                $file,
            );
            $after = $this->capture($file, $documentId, $award, $facts, $retained);
            if (
                $actor->value !== $this->authority()->value ||
                LedgerSchema::hash([
                    $result->basis,
                    $result->preview,
                    $result->file->metadata(),
                ]) !==
                    LedgerSchema::hash([
                        $after->basis,
                        $after->preview,
                        $after->file->metadata(),
                    ])
            ) {
                throw new ConcurrentModificationException();
            }
            return $result;
        });
    }

    private function capture(
        EntityId $file,
        string $documentId,
        #[\SensitiveParameter] array $award,
        #[\SensitiveParameter] array $facts,
        bool $retained,
    ): FederalSubmission {
        $record = $this->awards->originationBasis(
            new EntityId($award["student_id"]),
            $award["year"],
            $award["version"],
            retained: $retained,
        );
        $d = $record["definition"];
        $last = $record["history"][count($record["history"]) - 1];
        if (
            $record["id"] !== $award["id"] ||
            $last["event_id"] !== $award["event_id"] ||
            LedgerSchema::hash($d) !== $award["source_hash"]
        ) {
            throw new ConcurrentModificationException();
        }
        $today = $this->clock->now()->format("Y-m-d");
        FederalExchangeRules::facts($facts, $d["year"], $today);
        $doc = new CodDocumentId($documentId);
        if (
            $doc->source() !== $d["institution"]["source_routing_id"] ||
            new DateTimeImmutable($doc->created()) > $this->clock->now()
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Use the actual reviewed file identity and approved institutional routing.",
                ),
            );
        }
        $selected = null;
        foreach ($d["periods"] as $period) {
            if ($period["source"]["id"] === $facts["source_id"]) {
                $selected = $period["source"];
            }
        }
        if ($selected === null) {
            throw new InvalidArgumentException(
                trans(
                    "Select a current authorized period as the qualified COD annual origination basis.",
                ),
            );
        }
        $budget = EligibilitySources::budget();
        $case = $this->eligibility->load(new EntityId($selected['id']), $budget) ?? throw new CorruptHistoryException();
        if (
            $case["version"] !== $selected["version"] ||
            LedgerSchema::hash($case["definition"]) !== $selected["source_hash"]
        ) {
            throw new ConcurrentModificationException();
        }
        $e = $case["definition"];
        $payment = $e["pell_review"]["payment_review"];
        if (
            $payment["previous_paid_minor"] !== 0 ||
            $payment["current_paid_minor"] !== 0
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Reconcile existing institutional Pell payments before originating a new award.",
                ),
            );
        }
        foreach (["annual", "lifetime", "sequence"] as $cap) {
            $limit = $selected["limit"];
            if (
                BigRational::of($d["total_minor"])->isGreaterThan(
                    BigRational::ofFraction(
                        $limit[$cap . "_remaining_numerator"],
                        $limit[$cap . "_remaining_denominator"],
                    ),
                )
            ) {
                throw new InvalidArgumentException(
                    trans(
                        "The authorized school-year amount exceeds this COD origination basis.",
                    ),
                );
            }
        }
        $source = $e["sources"]["isir"];
        $isir = $this->isir->load(new EntityId($source['id']), $budget, lock: false);
        if ($isir === null) {
            throw new CorruptHistoryException();
        }
        $state = $isir["state"];
        $isirLast = $isir["history"][count($isir["history"]) - 1];
        if (
            $isir["version"] !== $source["version"] ||
            $isirLast["event_id"] !== $source["event_id"] ||
            LedgerSchema::hash($state) !== $source["source_hash"] ||
            ($state["person"]["person_id"] ?? null) !== $d["person_id"]
        ) {
            throw new ConcurrentModificationException();
        }
        $transaction = $state["transactions"][$state["latest"]];
        $personId = new EntityId($d["person_id"]);
        $person = $this->people->person($personId);
        $root = $this->ssns->read($personId, $budget);
        $ssn = $this->history->latest(
            new StreamReference(
                new PersonSsnId($personId->value),
                "person_ssn",
            ),
        );
        if ($ssn === null || $ssn->event->playhead() !== $root->playhead()) {
            throw new InvalidArgumentException(
                trans(
                    "A current protected SSN record is required for federal origination.",
                ),
            );
        }
        $private = $ssn->event->payload();
        if (
            $private["number"] === null ||
            $private["person_id"] !== $personId->value ||
            $private["owner_user_id"] !== $person->ownerUserId?->value ||
            $private["identity_version"] !== $person->identityVersion
        ) {
            throw new ConcurrentModificationException(
                trans("Refresh the protected federal identity record first."),
            );
        }
        $number = new SocialSecurityNumber($private["number"]);
        $cost = $e['pell_review']['cost_review']['result']['annual_display_minor'];
        $pell = [
            "FinancialAwardYear" => $d["year"] + 1,
            "FPSTransactionNumber" => $transaction["number"],
            "FinancialAwardAmount" => self::money($d["total_minor"]),
            "AttendanceCost" => self::money($cost),
            "VerificationStatusCode" => $facts["verification_status"],
            "EnrollmentDate" => $facts["enrollment_date"],
            "AdditionalEligibilityIndicator" =>
                $payment["annual_limit_percent"] === 150,
            "StudentEligibilityCode" => $facts["student_eligibility_code"],
        ];
        foreach (
            [
                "atb_administrator" => "AbilityToBenefitTestAdministratorCode",
                "atb_test" => "AbilityToBenefitTestCode",
                "atb_state" => "AbilityToBenefitStateCode",
                "atb_completed_on" => "AbilityToBenefitCompletionDate",
            ] as $key => $tag
        ) {
            if ($facts[$key] !== null) {
                $pell[$tag] = $facts[$key];
            }
        }
        $packet = new CodPellCommonRecord()->packet(
            $file,
            $doc,
            $d["institution"]["reporting_routing_id"],
            $d["institution"]["attended_routing_id"],
            [
                [
                    "Index" => [
                        "SSN" => $number->digits(),
                        "BirthDate" => $transaction["birth_date"],
                        "LastName" => $transaction["family_name"],
                    ],
                    "Name" => [
                        "FirstName" => $transaction["given_name"],
                        "LastName" => $transaction["family_name"],
                    ],
                    "Pell" => [$pell],
                ],
            ],
            $d["institution"]["source_kind"],
        );
        if (strlen($packet->bytes()) > FederalExchangeRules::MAX_WIRE_BYTES) {
            throw new InvalidArgumentException();
        }
        return new FederalSubmission(
            $packet,
            [
                "eligibility" => array_intersect_key(
                    $selected,
                    array_flip(["id", "version", "event_id", "source_hash"]),
                ),
                "isir" => array_intersect_key(
                    $source,
                    array_flip(["id", "version", "event_id", "source_hash"]),
                ),
                "ssn" => [
                    "id" => $personId->value,
                    "version" => $root->playhead(),
                    "event_id" => (string) $ssn->event->eventId(),
                ],
                "identity" => [
                    "person_id" => $personId->value,
                    "owner_user_id" => $person->ownerUserId->value,
                    "version" => $person->identityVersion,
                ],
                "software" => [
                    "provider" => CodPellCommonRecord::SOFTWARE_PROVIDER,
                    "version" => CodPellCommonRecord::SOFTWARE_VERSION,
                ],
            ],
            [
                "year" => $d["year"],
                "financial_award_year" => $d["year"] + 1,
                "amount_minor" => $d["total_minor"],
                "attendance_cost_minor" => $cost,
                "fps_transaction_number" => $transaction["number"],
                "enrollment_date" => $facts["enrollment_date"],
                "student_eligibility_code" =>
                    $facts["student_eligibility_code"],
                "verification_status" => $facts["verification_status"],
                "additional_eligibility" =>
                    $payment["annual_limit_percent"] === 150,
                "ssn_last_four" => $number->lastFour(),
                "currency" => "USD",
                "no_disbursements" => true,
            ],
        );
    }

    private static function money(int $minor): string
    {
        if ($minor < 0 || $minor > 9999999999) {
            throw new InvalidArgumentException();
        }
        return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    public function correlate(
        FederalFile $request,
        #[\SensitiveParameter] string $response,
    ): FederalResponse {
        return new CodPellResponseMatcher()->match($request, $response);
    }
    public function correlateWeb(FederalFile $origin, #[\SensitiveParameter] string $response): FederalResponse
    {
        return (new CodPellWebMatcher())->match($origin, $response);
    }
}
