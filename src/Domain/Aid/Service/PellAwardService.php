<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\PellAwardYearCatalog;
use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;

/** Authoritative unpaid award reservations. A disbursement always needs its own later command. */
final readonly class PellAwardService
{
    public function __construct(
        private PellAwardLedger $ledger,
        private PellFederalFence $fence,
        private EligibilityService $eligibility,
        private PellInstitutionPolicy $institution,
        private AccessRepository $roles,
        private StudentAccess $access,
        private AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    private function scope(
        EntityId $student,
        string $mode = "staff",
        bool $write = false,
    ): array {
        $scope = $this->eligibility->overpaymentAuthority($student, $mode);
        if ($mode === "staff") {
            foreach (
                ["sis:aid:read", ...$write ? ["sis:aid:award"] : []] as $duty
            ) {
                if (
                    $this->access->requirePermission($duty)->value !==
                        $scope["actor_id"] ||
                    !$this->roles->allows($scope["actor_id"], $duty)
                ) {
                    throw new AccessDeniedException();
                }
            }
        } elseif ($mode !== "owner" || $write) {
            throw new AccessDeniedException();
        }
        return $scope;
    }

    /** Internal paid-revision boundary; preserves independent award and financial duties. */
    public function paidRevisionAuthority(EntityId $student): array
    {
        $this->roles->lock();
        $scope = $this->scope($student, write: true);
        if (
            $this->access->requirePermission('sis:finance:post')->value !== $scope['actor_id'] ||
            !$this->roles->allows($scope['actor_id'], 'sis:finance:post')
        ) {
            throw new AccessDeniedException();
        }
        $this->people->lockPerson(new EntityId($scope['person_id']));
        $this->students->lock($student);
        return $scope;
    }

    private static function selections(array $definition): array
    {
        return array_map(
            static fn(array $period): array => [
                "id" => $period["source"]["id"],
                "version" => $period["source"]["version"],
                "amount_minor" => $period["amount_minor"],
            ],
            $definition["periods"],
        );
    }

    private function verify(array $definition, string $mode = "staff"): void
    {
        if (
            LedgerSchema::hash($definition["periods"]) !==
            LedgerSchema::hash(
                $this->eligibility->awardSources(
                    new EntityId($definition["student_id"]),
                    $definition["year"],
                    self::selections($definition),
                    false,
                    $mode,
                ),
            )
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function definition(
        EntityId $student,
        int $year,
        array $input,
        array $scope,
        ?array $before,
    ): array {
        if ($before !== null) {
            if ($before['financial_actions'] !== []) {
                throw new \InvalidArgumentException(\Codefy\Framework\Helpers\trans(
                    'Reconcile actual paid Pell before changing its authorization.'
                ));
            }
            $this->eligibility->verifyUnpaidAward(
                $student,
                $year,
                self::selections($before),
            );
        }
        if (($input["kind"] ?? null) === "cancel") {
            LedgerSchema::keys($input, ["kind", "qualified"]);
            if (
                $input["qualified"] !== true ||
                $before === null ||
                $before["cancelled"]
            ) {
                throw new \InvalidArgumentException();
            }
            $this->verify($before);
            return array_replace($before, [
                "cancelled" => true,
                "action_on" => $this->clock->now()->format("Y-m-d"),
            ]);
        }
        LedgerSchema::keys($input, PellAwardRules::INPUTS);
        if ($input["kind"] !== "authorize") {
            throw new \InvalidArgumentException();
        }
        $periods = $this->eligibility->awardSources(
            $student,
            $year,
            $input["periods"],
        );
        return [
            "student_id" => $student->value,
            "person_id" => $scope["person_id"],
            "year" => $year,
            "institution" => $this->institution->forYear($year),
            "periods" => $periods,
            ...array_diff_key($input, ["kind" => true, "periods" => true]),
            "cancelled" => false,
            "action_on" => $this->clock->now()->format("Y-m-d"),
            "total_minor" => PellAwardRules::total($periods),
            'exchange_ids' => $before['exchange_ids'] ?? [],
            'financial_actions' => [],
            'cash_ids' => [],
            'paid_revision' => null,
            'paid_allocation' => null,
        ];
    }

    private function proposal(
        EntityId $student,
        int $year,
        int $version,
        array $input,
        string $reason,
    ): array {
        PellAwardYearCatalog::requireAuthorization($year);
        EligibilityRules::catalog($year);
        SapRules::text($reason, 1000, multiline: true);
        $scope = $this->scope($student, write: true);
        $id = PellAwardLedger::id($student, $year);
        $record = $this->ledger->load($id);
        if (
            ($record["version"] ?? 0) !== $version ||
            $version < 0 ||
            $version >= 64
        ) {
            throw new ConcurrentModificationException();
        }
        if (
            $record !== null &&
            $record["definition"]["person_id"] !== $scope["person_id"]
        ) {
            throw new AccessDeniedException();
        }
        if ($record !== null) {
            $this->fence->requireAvailable($record);
        }
        $d = $this->definition(
            $student,
            $year,
            $input,
            $scope,
            $record["definition"] ?? null,
        );
        PellAwardRules::transition($record["definition"] ?? null, $d, $input["kind"]);
        return [
            "id" => $id->value,
            "version" => $version,
            'definition' => $d,
            'kind' => $input['kind'],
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
        return $this->transactions->run(function () use (
            $student,
            $year,
            $version,
            $input,
            $reason,
        ): array {
            $this->roles->lock();
            $p = $this->proposal($student, $year, $version, $input, $reason);
            $scope = $this->scope($student, write: true);
            $actor = new EntityId($scope["actor_id"]);
            $operation = EntityId::generate();
            $this->audit->record(
                $actor,
                "pell_award.reviewed",
                new EntityId($p["id"]),
            );
            if (
                LedgerSchema::hash($p) !==
                LedgerSchema::hash(
                    $this->proposal($student, $year, $version, $input, $reason),
                )
            ) {
                throw new ConcurrentModificationException();
            }
            return [
                "proposal" => $p,
                "operation_id" => $operation->value,
                "review_token" => $this->proof->issue(
                    "pell_award",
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
            $scope = $this->scope($student, write: true);
            $actor = new EntityId($scope["actor_id"]);
            $this->people->lockPerson(new EntityId($scope["person_id"]));
            $this->students->lock($student);
            $id = PellAwardLedger::id($student, $year);
            $record = $this->ledger->load($id);
            foreach ($record["history"] ?? [] as $item) {
                if ($item["operation_id"] !== $operation->value) {
                    continue;
                }
                if (
                    $item["actor_id"] !== $actor->value ||
                    $item["version"] !== $version + 1 ||
                    $item["reason"] !== $reason ||
                    $item['kind'] !== $input['kind'] ||
                    $item["input_hash"] !== LedgerSchema::hash($input) ||
                    $item["definition"]["person_id"] !== $scope["person_id"]
                ) {
                    throw new AccessDeniedException();
                }
                $p = [
                    "id" => $id->value,
                    "version" => $version,
                    'definition' => $item['definition'],
                    'kind' => $item['kind'],
                    "reason" => $reason,
                    "basis_hash" => $item["basis_hash"],
                    "input_hash" => $item["input_hash"],
                ];
                $this->proof->validate(
                    $token,
                    "pell_award",
                    $input["kind"],
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true,
                );
                $this->verify($p["definition"]);
                if ($scope !== $this->scope($student, write: true)) {
                    throw new ConcurrentModificationException();
                }
                return [
                    "id" => $id->value,
                    "version" => $item["version"],
                    "event_id" => $item["event_id"],
                ];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $p = $this->proposal($student, $year, $version, $input, $reason);
            $this->proof->validate(
                $token,
                "pell_award",
                $input["kind"],
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            $saved = $this->ledger->record(
                $id,
                $p['definition'],
                $p['kind'],
                $version,
                $p["basis_hash"],
                $p["input_hash"],
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    reason: $reason,
                ),
            );
            $this->audit->record($actor, "pell_award.recorded", $id);
            if (
                $scope !== $this->scope($student, write: true) ||
                LedgerSchema::hash($p["definition"]) !==
                    LedgerSchema::hash(
                        $this->definition(
                            $student,
                            $year,
                            $input,
                            $scope,
                            $record["definition"] ?? null,
                        ),
                    )
            ) {
                throw new ConcurrentModificationException();
            }
            $this->verify($p['definition']);
            $this->fence->requireAvailable($this->ledger->load($id));
            $this->proof->validate(
                $token,
                "pell_award",
                $input["kind"],
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            if (
                ($this->ledger->load($id)["version"] ?? null) !==
                    $saved["version"] ||
                $scope !== $this->scope($student, write: true)
            ) {
                throw new ConcurrentModificationException();
            }
            return $saved;
        });
    }

    /** Internal exchange callers still require their own independent exchange and sensitive-data duties. */
    public function exchangeAuthority(EntityId $student): array
    {
        return $this->scope($student);
    }

    /** Internal recipient-cash boundary; owner reads still require the signed-in canonical person. */
    public function cashAuthority(EntityId $student, string $mode = 'staff'): array
    {
        return $this->scope($student, $mode);
    }

    public function verifyExchangeUnpaid(EntityId $student, int $year, int $version): array
    {
        $scope = $this->scope($student);
        $r = $this->ledger->load(PellAwardLedger::id($student, $year)) ?? throw new RecordNotFoundException();
        $d = $r['history'][$version - 1]['definition'] ?? throw new RecordNotFoundException();
        if ($d['person_id'] !== $scope['person_id']) {
            throw new AccessDeniedException();
        }
        $this->verify($d);
        $unpaid = $this->eligibility->verifyUnpaidAward($student, $year, self::selections($d));
        if ($scope !== $this->scope($student)) {
            throw new ConcurrentModificationException();
        }
        return $unpaid;
    }

    public function linkExchange(EntityId $student, int $year, int $version, EntityId $file): array
    {
        return $this->transactions->run(function () use ($student, $year, $version, $file): array {
            $this->roles->lock();
            $scope = $this->scope($student);
            $this->people->lockPerson(new EntityId($scope['person_id']));
            $this->students->lock($student);
            foreach (['sis:aid:exchange:read', 'sis:aid:exchange:submit'] as $duty) {
                if (
                    $this->access->requirePermission($duty)->value !== $scope['actor_id'] ||
                    !$this->roles->allows($scope['actor_id'], $duty)
                ) {
                    throw new AccessDeniedException();
                }
            }
            $id = PellAwardLedger::id($student, $year);
            $parent = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            if ($parent['version'] !== $version || $parent['definition']['person_id'] !== $scope['person_id']) {
                throw new ConcurrentModificationException();
            }
            $child = $this->fence->exchanges->load($file) ?? throw new RecordNotFoundException();
            $first = $child['history'][0];
            $r = $child['state']['request'];
            if ($r['facts']['purpose'] === 'origination') {
                $this->fence->requireAvailable($parent);
            } elseif ($parent['definition']['financial_actions'] === []) {
                throw new ConcurrentModificationException();
            }
            $last = $parent['history'][count($parent['history']) - 1];
            if (
                $child['version'] !== 1 || $child['state']['status'] !== 'prepared' ||
                $first['actor_id'] !== $scope['actor_id'] || LedgerSchema::hash($r['award']) !== LedgerSchema::hash(
                    ['id' => $id->value, 'version' => $version, 'event_id' => $last['event_id'],
                    'source_hash' => LedgerSchema::hash($parent['definition'])]
                )
            ) {
                throw new ConcurrentModificationException();
            }
            $d = $parent['definition'];
            $d['exchange_ids'][] = $file->value;
            $saved = $this->ledger->record(
                $id,
                $d,
                'link_exchange',
                $version,
                $first['basis_hash'],
                $first['input_hash'],
                new EventContext(
                    new EntityId($scope['actor_id']),
                    $this->clock->now(),
                    PellFederalFence::operation(new EntityId($first['operation_id'])),
                    causation: new EntityId($first['event_id']),
                    reason: $first['reason']
                )
            );
            $this->audit->record(new EntityId($scope['actor_id']), 'pell_award.federal_linked', $id);
            $after = $this->ledger->load($id);
            if ($after['version'] !== $saved['version'] || $scope !== $this->scope($student)) {
                throw new ConcurrentModificationException();
            }
            PellFederalFence::verify($after, $this->fence->exchanges->load($file));
            return $saved;
        });
    }

    /** Restricted actual financial reporting basis; current authority is always required. */
    public function financialExchangeBasis(EntityId $student, int $year, int $version): array
    {
        $this->roles->lock();
        $scope = $this->scope($student);
        $this->people->lockPerson(new EntityId($scope['person_id']));
        $this->students->lock($student);
        $r = $this->ledger->load(PellAwardLedger::id($student, $year)) ?? throw new RecordNotFoundException();
        if ($version < 1 || $version > $r['version']) {
            throw new ConcurrentModificationException();
        }
        foreach (array_slice($r['history'], $version) as $later) {
            if ($later['kind'] !== 'link_exchange') {
                throw new ConcurrentModificationException();
            }
        }
        $r = array_replace($r, ['version' => $version, 'definition' => $r['history'][$version - 1]['definition'],
            'history' => array_slice($r['history'], 0, $version)]);
        $d = $r['definition'];
        if ($d['person_id'] !== $scope['person_id']) {
            throw new AccessDeniedException();
        }
        $this->verify($d);
        if ($d['cancelled'] || $d['financial_actions'] === [] || $scope !== $this->scope($student)) {
            throw new ConcurrentModificationException();
        }
        return $r;
    }

    /** Restricted internal boundary for federal origination; callers never receive it through owner routes. */
    public function originationBasis(
        EntityId $student,
        int $year,
        int $version,
        bool $retained = false,
    ): array {
        $scope = $this->scope($student);
        $record = $this->ledger->load(PellAwardLedger::id($student, $year));
        if ($record === null || $version < 1 || $version > $record['version']) {
            throw new ConcurrentModificationException();
        }
        foreach (array_slice($record['history'], $version) as $later) {
            if (
                !in_array(
                    $later['kind'],
                    $retained ? ['link_exchange', 'disburse', 'link_cash'] : ['link_exchange'],
                    true
                )
            ) {
                throw new ConcurrentModificationException();
            }
        }
        $record = array_replace($record, ['version' => $version,
            'definition' => $record['history'][$version - 1]['definition'],
            'history' => array_slice($record['history'], 0, $version)]);
        $d = $record['definition'];
        if ($d['person_id'] !== $scope['person_id']) {
            throw new AccessDeniedException();
        }
        $this->verify($d);
        $this->eligibility->verifyUnpaidAward($student, $year, self::selections($d));
        if (
            $d['cancelled'] || (!$retained && $d['financial_actions'] !== []) ||
            LedgerSchema::hash($d['institution']) !==
            LedgerSchema::hash($this->institution->forYear($year)) ||
            !$this->eligibility->awardSourcesCurrent($student, $year, $d['periods'], sameDay: !$retained)
        ) {
            throw new ConcurrentModificationException();
        }
        if ($scope !== $this->scope($student)) {
            throw new ConcurrentModificationException();
        }
        return $record;
    }

    public function context(EntityId $student, int $year): array
    {
        return $this->transactions->run(function () use (
            $student,
            $year,
        ): array {
            $this->roles->lock();
            $scope = $this->scope($student, write: true);
            try {
                $institution = $this->institution->forYear($year);
                PellAwardRules::institution($institution);
            } catch (\InvalidArgumentException) {
                $institution = null;
            }
            $view = $this->show($student, $year);
            $items = $institution === null ? [] : $this->eligibility->awardChoices($student, $year);
            if (
                $scope !== $this->scope($student, write: true) ||
                ($institution !== null && LedgerSchema::hash($institution) !==
                    LedgerSchema::hash($this->institution->forYear($year)))
            ) {
                throw new ConcurrentModificationException();
            }
            return $view + [
                'items' => $items,
                'institution' => $institution,
                'institution_ready' => $institution !== null,
            ];
        });
    }

    private static function summary(array $d): array
    {
        $paid = \Domain\Aid\ValueObject\PellFinancialActions::paid($d);
        $actions = $d['financial_actions'];
        $revision = $d['paid_revision'];
        $allocation = $d['paid_allocation'];
        return [
            "year" => $d["year"],
            "action_on" => $allocation['on'] ?? ($revision !== null ? $revision['on']
                : ($actions === [] ? $d['action_on'] : $actions[count($actions) - 1]['posted_on'])),
            "status" => $allocation !== null ? 'paid_allocation_pending' : ($revision !== null
                ? 'paid_revision_pending' : ($d['cancelled'] ? 'cancelled'
                : ($paid === 0 ? 'authorized' : ($paid < $d['total_minor'] ? 'partially_disbursed' : 'disbursed')))),
            "reserved_minor" => $d["cancelled"] || $revision !== null ? 0 : $d["total_minor"] - $paid,
            'revision_target_minor' => $revision['preview']['target_minor'] ?? null,
            'revision_effective_on' => $revision['effective_on'] ?? null,
            'allocation_approved_minor' => $allocation['preview']['approved_minor'] ?? null,
            'allocation_effective_on' => $allocation['choice']['effective_on'] ?? null,
            'allocation_periods' => array_map(static fn(array $p): array => [
                'starts_on' => $p['period']['starts_on'], 'ends_on' => $p['period']['ends_on'],
                'approved_minor' => $p['approved_minor'],
            ], $allocation['preview']['periods'] ?? []),
            'paid_minor' => $paid,
            "currency" => "USD",
            "periods" => array_map(
                static fn(array $period): array => [
                    "starts_on" => $period["source"]["starts_on"],
                    "ends_on" => $period["source"]["ends_on"],
                    "authorized_minor" => $period["amount_minor"],
                    'paid_minor' => \Domain\Aid\ValueObject\PellFinancialActions::paid($d, $period['source']['id']),
                ],
                $d["periods"],
            ),
        ];
    }

    private function currentSources(EntityId $student, int $year, #[\SensitiveParameter] array $d, string $mode): bool
    {
        if ($d['cancelled'] || $d['paid_revision'] !== null) {
            return false;
        }
        try {
            if (LedgerSchema::hash($d['institution']) !== LedgerSchema::hash($this->institution->forYear($year))) {
                return false;
            }
        } catch (\InvalidArgumentException) {
            return false;
        }
        return $this->eligibility->awardSourcesCurrent(
            $student,
            $year,
            $d['periods'],
            $mode,
            sameDay: $d['financial_actions'] === []
        );
    }

    public function show(
        EntityId $student,
        int $year,
        string $mode = "staff",
        ?int $version = null,
        int $before = 65,
    ): array {
        if ($before < 1 || $before > 65) {
            throw new \InvalidArgumentException();
        }
        return $this->transactions->run(function () use (
            $student,
            $year,
            $mode,
            $version,
            $before,
        ): array {
            $this->roles->lock();
            $scope = $this->scope($student, $mode);
            EligibilityRules::catalog($year);
            $id = PellAwardLedger::id($student, $year);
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
            $this->verify($d, $mode);
            $current = $selected === $record['version'] && $this->currentSources($student, $year, $d, $mode);
            if ($mode === "staff") {
                $this->audit->record(
                    new EntityId($scope["actor_id"]),
                    "pell_award.read",
                    $id,
                );
            }
            if (
                $scope !== $this->scope($student, $mode) ||
                $record['version'] !== $this->ledger->load($id)['version'] ||
                ($selected === $record['version'] && $current !== $this->currentSources($student, $year, $d, $mode))
            ) {
                throw new ConcurrentModificationException();
            }
            $history = array_values(
                array_filter(
                    array_reverse($record["history"]),
                    static fn(array $h): bool => $h['version'] < $before &&
                        ($mode === 'staff' || !in_array($h['kind'], ['link_exchange', 'link_cash'], true)),
                ),
            );
            $more = count($history) > 10;
            $history = array_slice($history, 0, 10);
            return [
                "id" => $id->value,
                "version" => $record["version"],
                "selected_version" => $selected,
                "summary" => self::summary($d),
                "sources_current" => $current,
                "history" => array_map(
                    static fn(array $h): array => [
                        "version" => $h["version"],
                        "summary" => self::summary($h["definition"]),
                    ] +
                        ($mode === "staff"
                            ? array_intersect_key(
                                $h,
                                array_flip(["actor_id", "reason", "event_id"]),
                            )
                            : []),
                    $history,
                ),
                "next_before" => $more
                    ? $history[count($history) - 1]["version"]
                    : null,
                ...$mode === 'staff' ? ['definition' => array_replace($d, ['paid_revision' =>
                    \Domain\Aid\ValueObject\PellPaidRevisionRules::publicView($d['paid_revision']),
                    'paid_allocation' => \Domain\Aid\ValueObject\PellPaidAllocationRules::publicView(
                        $d['paid_allocation']
                    ),
                    'financial_actions' => array_map(
                        static fn(array $a): array => array_diff_key($a, ['authorization' => true]),
                        $d['financial_actions']
                    )]),
                    'federal_blocked' => $this->fence->blocked($record),
                    'financial_blocked' => $d['financial_actions'] !== []] : [],
            ];
        });
    }
}
