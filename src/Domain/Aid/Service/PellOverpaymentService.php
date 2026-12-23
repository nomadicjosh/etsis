<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\PellOverpaymentRules;
use Domain\Aid\ValueObject\PellOverpaymentNotices;
use Domain\Aid\ValueObject\PellRepaymentEvidence;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;

use function Codefy\Framework\Helpers\trans;

final readonly class PellOverpaymentService
{
    public function __construct(
        private PellOverpaymentLedger $ledger,
        private EligibilityService $eligibility,
        private AccessRepository $roles,
        private AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    private function proposal(EntityId $student, int $year, int $version, array $input, string $reason): array
    {
        SapRules::text($reason, 1000, multiline: true);
        $scope = $this->eligibility->overpaymentAuthority($student, write: true);
        PellOverpaymentRules::catalog($year);
        $id = PellOverpaymentLedger::id($student, $year);
        $record = $this->ledger->load($id);
        if (($record["version"] ?? 0) !== $version || $version < 0 || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        if (($input["kind"] ?? null) === "withdraw") {
            LedgerSchema::keys($input, ["kind", "qualified"]);
            if ($record === null || $record["definition"]["withdrawn"] || $input["qualified"] !== true) {
                throw new \InvalidArgumentException();
            }
            $definition = array_replace($record["definition"], [
                "withdrawn" => true,
                "action_on" => $this->clock->now()->format("Y-m-d"),
            ]);
            $this->eligibility->verifyOverpaymentSources($student, $year, $definition["sources"]);
        } elseif (($input["kind"] ?? null) === "assess") {
            LedgerSchema::keys($input, ["kind", ...PellOverpaymentRules::INPUTS]);
            $sources = $this->eligibility->overpaymentSources($student, $year, write: true);
            $rules = PellOverpaymentRules::catalog($year);
            $definition = [
                "student_id" => $student->value,
                "person_id" => $scope["person_id"],
                "year" => $year,
                "reviewed_on" => $this->clock->now()->format("Y-m-d"),
                "action_on" => $this->clock->now()->format("Y-m-d"),
                "withdrawn" => false,
                "sources" => $sources,
                "rules" => $rules,
                "result" => PellOverpaymentRules::calculate($sources, $rules),
                'notices' => $record['definition']['notices'] ?? [],
                'repayments' => $record['definition']['repayments'] ?? [],
                ...array_diff_key($input, ["kind" => true]),
            ];
        } elseif (in_array($input['kind'] ?? null, PellOverpaymentNotices::KINDS, true)) {
            if ($record === null) {
                throw new RecordNotFoundException();
            }
            $before = $record['definition'];
            if ($input['kind'] === 'notice') {
                if (
                    $before['result']['review_minor'] >
                    PellRepaymentEvidence::maximumKnownPrincipal($record['history'], $before)
                ) {
                    throw new \InvalidArgumentException(
                        trans('Reconcile recorded student cash before another repayment demand.')
                    );
                }
                $sources = $this->eligibility->overpaymentSources($student, $year, write: true);
                if (
                    LedgerSchema::hash($sources) !== LedgerSchema::hash($before['sources']) ||
                    LedgerSchema::hash($before['rules']) !== LedgerSchema::hash(PellOverpaymentRules::catalog($year))
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            $last = $record['history'][$version - 1];
            $definition = PellOverpaymentNotices::apply(
                $before,
                $input,
                ['version' => $version, 'event_id' => $last['event_id'],
                    'source_hash' => LedgerSchema::hash($before)],
                $this->clock->now()->format('Y-m-d')
            );
            PellOverpaymentNotices::verifyHistory(
                $record['history'],
                $definition,
                $this->clock->now()->format('Y-m-d')
            );
            $this->eligibility->verifyOverpaymentSources($student, $year, $definition['sources']);
        } elseif (in_array($input['kind'] ?? null, PellRepaymentEvidence::KINDS, true)) {
            if ($record === null) {
                throw new RecordNotFoundException();
            }
            if ($input['kind'] === 'repayment_plan') {
                $sources = $this->eligibility->overpaymentSources($student, $year, write: true);
                if (
                    LedgerSchema::hash($sources) !== LedgerSchema::hash($record['definition']['sources']) ||
                    LedgerSchema::hash($record['definition']['rules']) !==
                        LedgerSchema::hash(PellOverpaymentRules::catalog($year))
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            $last = $record['history'][$version - 1];
            $definition = PellRepaymentEvidence::apply($record['definition'], $input, [
                'version' => $version, 'event_id' => $last['event_id'],
                'source_hash' => LedgerSchema::hash($record['definition']),
            ], $this->clock->now()->format('Y-m-d'));
            PellRepaymentEvidence::verifyHistory($record['history'], $definition, $this->clock->now()->format('Y-m-d'));
            $this->eligibility->verifyOverpaymentSources($student, $year, $definition['sources']);
        } else {
            throw new \InvalidArgumentException();
        }
        if ($definition["person_id"] !== $scope["person_id"]) {
            throw new AccessDeniedException();
        }
        PellOverpaymentRules::transition($record["definition"] ?? null, $definition);
        return [
            "id" => $id->value,
            "version" => $version,
            "definition" => $definition,
            "reason" => $reason,
            "basis_hash" => LedgerSchema::hash($scope),
            "input_hash" => LedgerSchema::hash($input),
        ];
    }

    public function review(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): array {
        return $this->transactions->run(function () use ($student, $year, $version, $input, $reason): array {
            $p = $this->proposal($student, $year, $version, $input, $reason);
            $scope = $this->eligibility->overpaymentAuthority($student, write: true);
            $actor = new EntityId($scope["actor_id"]);
            $operation = EntityId::generate();
            $this->audit->record($actor, "pell_overpayment.reviewed", new EntityId($p["id"]));
            if (
                LedgerSchema::hash($p) !==
                LedgerSchema::hash($this->proposal($student, $year, $version, $input, $reason))
            ) {
                throw new ConcurrentModificationException();
            }
            return [
                "proposal" => $p,
                'repayments' => PellRepaymentEvidence::summary($p['definition']['repayments'] ?? []),
                'repayment_state' => PellRepaymentEvidence::state($p['definition']['repayments'] ?? []),
                "operation_id" => $operation->value,
                "review_token" => $this->proof->issue(
                    "pell_overpayment",
                    $input["kind"],
                    new EntityId($p["id"]),
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                ),
            ];
        });
    }

    public function confirm(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($student, $year, $version, $input, $reason, $operation, $token, false);
    }

    /** Reads back a confirmed operation by its id; records no new fact and throws when none was recorded. */
    public function confirmed(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($student, $year, $version, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        EntityId $student,
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $version,
            $input,
            $reason,
            $operation,
            $token,
            $replay,
        ): array {
            $this->roles->lock();
            $scope = $this->eligibility->overpaymentAuthority($student, write: true);
            $actor = new EntityId($scope["actor_id"]);
            $this->people->lockPerson(new EntityId($scope["person_id"]));
            $this->students->lock($student);
            $id = PellOverpaymentLedger::id($student, $year);
            $record = $this->ledger->load($id);
            foreach ($record["history"] ?? [] as $item) {
                if ($item["operation_id"] !== $operation->value) {
                    continue;
                }
                if (
                    $item["actor_id"] !== $actor->value ||
                    $item["version"] !== $version + 1 ||
                    $item["reason"] !== $reason ||
                    $item["input_hash"] !== LedgerSchema::hash($input) ||
                    $item["definition"]["person_id"] !== $scope["person_id"]
                ) {
                    throw new AccessDeniedException();
                }
                $p = [
                    "id" => $id->value,
                    "version" => $version,
                    "definition" => $item["definition"],
                    "reason" => $reason,
                    "basis_hash" => $item["basis_hash"],
                    "input_hash" => $item["input_hash"],
                ];
                $this->proof->validate(
                    $token,
                    "pell_overpayment",
                    $input["kind"],
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true,
                );
                $this->eligibility->overpaymentAuthority($student, write: true);
                return ["id" => $id->value, "version" => $item["version"], "event_id" => $item["event_id"]];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $p = $this->proposal($student, $year, $version, $input, $reason);
            $this->proof->validate(
                $token,
                "pell_overpayment",
                $input["kind"],
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            $saved = $this->ledger->record(
                $id,
                $p["definition"],
                $version,
                $p["basis_hash"],
                $p["input_hash"],
                new \Domain\Shared\EventSourcing\EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    reason: $reason,
                ),
            );
            $this->audit->record($actor, "pell_overpayment.recorded", $id);
            if ($scope !== $this->eligibility->overpaymentAuthority($student, write: true)) {
                throw new ConcurrentModificationException();
            }
            $d = $p["definition"];
            if (
                in_array($input['kind'], ['assess', 'notice', 'repayment_plan'], true) &&
                LedgerSchema::hash($d["sources"]) !==
                    LedgerSchema::hash($this->eligibility->overpaymentSources($student, $year, write: true))
            ) {
                throw new ConcurrentModificationException();
            }
            $this->eligibility->verifyOverpaymentSources($student, $year, $d["sources"]);
            $this->proof->validate(
                $token,
                "pell_overpayment",
                $input["kind"],
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            if (
                ($this->ledger->load($id)["version"] ?? null) !== $saved["version"] ||
                $scope !== $this->eligibility->overpaymentAuthority($student, write: true)
            ) {
                throw new ConcurrentModificationException();
            }
            return $saved;
        });
    }

    public function show(EntityId $student, int $year, string $mode = "staff", ?int $version = null): array
    {
        return $this->transactions->run(function () use ($student, $year, $mode, $version): array {
            $this->roles->lock();
            $scope = $this->eligibility->overpaymentAuthority($student, $mode);
            PellOverpaymentRules::catalog($year);
            $id = PellOverpaymentLedger::id($student, $year);
            $record = $this->ledger->load($id);
            if ($record === null) {
                if ($version !== null) {
                    throw new RecordNotFoundException();
                }
                return [
                    "id" => $id->value,
                    "version" => 0,
                    "selected_version" => 0,
                    "summary" => null,
                    "history" => [],
                    "sources_current" => false,
                ];
            }
            $selected = $version ?? $record["version"];
            $item = $record["history"][$selected - 1] ?? throw new RecordNotFoundException();
            $d = $item["definition"];
            if ($d["person_id"] !== $scope["person_id"]) {
                throw new AccessDeniedException();
            }
            $this->eligibility->verifyOverpaymentSources($student, $year, $d["sources"], $mode);
            if ($mode === "staff") {
                $this->audit->record(new EntityId($scope["actor_id"]), "pell_overpayment.read", $id);
            }
            $current = false;
            if ($selected === $record["version"] && !$d["withdrawn"]) {
                try {
                    $current =
                        $this->eligibility->overpaymentSourcesCurrent(
                            $student,
                            $year,
                            $d["sources"],
                            $mode,
                        ) &&
                        LedgerSchema::hash($d["rules"]) ===
                            LedgerSchema::hash(PellOverpaymentRules::catalog($year));
                } catch (\InvalidArgumentException | ConcurrentModificationException) {
                    $current = false;
                }
            }
            $summary = static fn(array $d): array => [
                "year" => $d["year"],
                "reviewed_on" => $d["reviewed_on"],
                "action_on" => $d["action_on"],
                "withdrawn" => $d["withdrawn"],
                "status" => $d["result"]["status"],
            ];
            $result = [
                "id" => $id->value,
                "version" => $record["version"],
                "selected_version" => $selected,
                "summary" => $summary($d),
                "sources_current" => $current,
                "history" => array_map(
                    static fn(array $h): array => [
                        "version" => $h["version"],
                        "recorded_at" => $h["recorded_at"],
                        "summary" => $summary($h["definition"]),
                    ],
                    array_reverse($record["history"]),
                ),
                'notices' => PellOverpaymentNotices::summary($d['notices'] ?? []),
                'repayments' => PellRepaymentEvidence::summary($d['repayments'] ?? []),
            ];
            foreach ($d['notices'] ?? [] as $index => $notice) {
                $original = $record['history'][$notice['basis']['version'] - 1]['definition'];
                $result['notices'][$index]['assessment_current'] = $current && !$d['withdrawn'] &&
                    LedgerSchema::hash(PellOverpaymentNotices::assessment($original)) ===
                    LedgerSchema::hash(PellOverpaymentNotices::assessment($d));
            }
            if ($mode === "staff") {
                $result += ["definition" => $d, "reason" => $item["reason"], "actor_id" => $item["actor_id"]];
                $result['repayment_state'] = PellRepaymentEvidence::state($d['repayments'] ?? []);
            }
            if ($scope !== $this->eligibility->overpaymentAuthority($student, $mode)) {
                throw new ConcurrentModificationException();
            }
            return $result;
        });
    }

    public function context(EntityId $student, int $year): array
    {
        $this->eligibility->overpaymentAuthority($student, write: true);
        $view = $this->show($student, $year);
        $sources = $this->eligibility->overpaymentSources($student, $year, write: true);
        $rules = PellOverpaymentRules::catalog($year);
        return $view + [
            "sources" => $sources,
            "rules" => $rules,
            "result" => PellOverpaymentRules::calculate($sources, $rules),
        ];
    }

    public function procedureContext(EntityId $student, int $year): array
    {
        return $this->transactions->run(function () use ($student, $year): array {
            $scope = $this->eligibility->overpaymentAuthority($student, write: true);
            $view = $this->show($student, $year);
            if ($scope !== $this->eligibility->overpaymentAuthority($student, write: true)) {
                throw new ConcurrentModificationException();
            }
            return $view + ['procedure_rules' => PellOverpaymentNotices::catalog($year),
                'repayment_rules' => PellRepaymentEvidence::catalog($year),
                'action_id' => EntityId::generate()->value];
        });
    }
}
