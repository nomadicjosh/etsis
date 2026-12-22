<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\TermNeed;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Term cost estimates. No charges, financial-need calculation or federal award authorization. */
final readonly class AttendanceBudgetService
{
    public const string READ = 'sis:aid:costs:read';
    public const string MANAGE = 'sis:aid:costs:manage';
    public const string ASSIGN = 'sis:aid:costs:assign';

    public function __construct(
        private AttendanceBudgetLedger $ledger,
        private AdmissionsRepository $people,
        private AccountRepository $accounts,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private HistoricalEventEvidence $evidence,
        private TermNeedSources $needSources,
    ) {
    }

    private function actor(string $mode, ?string $duty = null, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        if ($mode === 'staff') {
            foreach (
                array_unique([self::READ, 'sis:finance:read', 'sis:student:read',
                ...($duty === null ? [] : [$duty])]) as $p
            ) {
                if (
                    $this->access->requirePermission($p)->value !== $actor->value ||
                    !$this->roles->allows($actor->value, $p)
                ) {
                    throw new AccessDeniedException();
                }
            }
        } elseif ($mode !== 'owner' || $duty !== null) {
            throw new AccessDeniedException();
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function scope(EntityId $id, string $mode, EntityId $actor): array
    {
        $row = $this->ledger->records->account($id);
        $student = $this->people->student(new EntityId($row['student_id']));
        $person = $this->people->person($student->personId);
        if ($person->ownerUserId === null || ($mode === 'owner' && $person->ownerUserId->value !== $actor->value)) {
            throw new AccessDeniedException();
        }
        $a = $this->accounts->get(new AccountId($id->value), new HistoryReadBudget());
        if (
            $a->studentId()->value !== $student->id->value || $a->termId()->value !== $row['term_id'] ||
            $a->balance()->currency !== $row['currency']
        ) {
            throw new CorruptHistoryException();
        }
        return ['account_id' => $id->value, 'student_id' => $student->id->value, 'person_id' => $person->id->value,
            'term_id' => $row['term_id'], 'currency' => $row['currency'], 'owner_id' => $person->ownerUserId->value,
            'identity' => [$person->identityVersion, $person->institutionalId->value, $person->givenName,
                $person->familyName]];
    }

    private static function budgetContext(array $scope): array
    {
        return array_intersect_key($scope, array_flip(['account_id', 'student_id', 'term_id', 'currency']));
    }

    private function sources(?EntityId $account, array $input, EntityId $actor): array
    {
        if ($account === null) {
            LedgerSchema::keys($input, ['name', 'year', 'term_id', 'currency', 'costs', 'active']);
            $term = $this->ledger->records->term(new EntityId($input['term_id']));
            $d = ['kind' => 'preset', 'name' => $input['name'], 'year' => $input['year'], 'term' => $term,
                'currency' => $input['currency'], 'costs' => $input['costs'], 'active' => $input['active']];
            return [$d, LedgerSchema::hash($term)];
        }
        LedgerSchema::keys($input, ['preset_id', 'costs', 'active', 'adjustment_reference',
            ...(array_key_exists('need_removed', $input) ? ['need_removed'] : []),
            ...(array_key_exists('need_review', $input) ? ['need_review'] : [])]);
        $scope = $this->scope($account, 'staff', $actor);
        $p = $this->ledger->load(new EntityId($input['preset_id'])) ?? throw new RecordNotFoundException();
        $d = $p['definition'];
        if ($d['kind'] === 'preset' && $input['active'] === false) {
            if (array_key_exists('need_review', $input)) {
                throw new \InvalidArgumentException();
            }
            $old = $this->ledger->load(AttendanceBudgetLedger::studentId($account, $d['year']))
            ?? throw new RecordNotFoundException();
            $old = $old['definition'];
            if (isset($old['need_review'])) {
                $this->actor('staff', IsirService::READ, $actor);
            }
            if (
                $old['kind'] !== 'student' || $old['preset']['id'] !== $p['id'] ||
                $old['student_id'] !== $scope['student_id'] || $old['person_id'] !== $scope['person_id'] ||
                LedgerSchema::hash($old['costs']) !== LedgerSchema::hash($input['costs']) ||
                $old['adjustment_reference'] !== $input['adjustment_reference']
            ) {
                throw new AccessDeniedException();
            }
            $old['active'] = false;
            return [$old, LedgerSchema::hash([$scope, $old['preset']])];
        }
        if (
            $d['kind'] !== 'preset' || !$d['active'] || $d['term']['id'] !== $scope['term_id'] ||
            $d['currency'] !== $scope['currency'] || LedgerSchema::hash($d['term']) !==
                LedgerSchema::hash($this->ledger->records->term(new EntityId($scope['term_id'])))
        ) {
            throw new \InvalidArgumentException(
                trans('Choose an available budget publication for this account currency and current term.'),
            );
        }
        $d = array_replace($d, [
            'kind' => 'student', 'account_id' => $account->value, 'student_id' => $scope['student_id'],
            'person_id' => $scope['person_id'], 'costs' => $input['costs'], 'active' => $input['active'],
            'adjustment_reference' => $input['adjustment_reference'],
            'preset' => ['id' => $p['id'], 'version' => $p['version'],
                'event_id' => $p['history'][count($p['history']) - 1]['event_id'], 'definition' => $p['definition']],
        ]);
        if (array_key_exists('need_removed', $input)) {
            if ($input['need_removed'] !== true || isset($input['need_review'])) {
                throw new \InvalidArgumentException();
            }
            $this->actor('staff', IsirService::READ, $actor);
        }
        $previous = $this->ledger->load(AttendanceBudgetLedger::studentId($account, $d['year']));
        if (
            isset($previous['definition']['need_review']) && !isset($input['need_review']) &&
            ($input['need_removed'] ?? false) !== true
        ) {
            throw new \InvalidArgumentException(trans(
                'Explicitly retain or withdraw the current financial-need review.'
            ));
        }
        if (array_key_exists('need_review', $input)) {
            $this->actor('staff', IsirService::READ, $actor);
            $d['need_review'] = $this->needSources->collect($input['need_review'], $scope, $d);
        }
        return [$d, LedgerSchema::hash([$scope, $p['id'], $p['version'], $p['definition']])];
    }

    private function proposal(
        ?EntityId $id,
        int $version,
        ?EntityId $account,
        array $input,
        string $reason,
        EntityId $op
    ): array {
        AttendanceCosts::text($reason, 1000, multiline: true);
        [$d, $basis] = $this->sources($account, $input, $this->actor(
            'staff',
            $account === null ? self::MANAGE : self::ASSIGN
        ));
        AttendanceCosts::validate($d);
        $target = $account === null ? ($id ?? $op) : AttendanceBudgetLedger::studentId($account, $d['year']);
        if ($id !== null && $id->value !== $target->value) {
            throw new ConcurrentModificationException();
        }
        $old = $this->ledger->load($target);
        if ($account !== null && $version === 0 && $old !== null) {
            throw new \InvalidArgumentException(
                trans('An estimate already exists for this account and award year. Open it to record a revision.'),
            );
        }
        if (($old['version'] ?? 0) !== $version || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        AttendanceCosts::transition($old['definition'] ?? null, $d);
        return ['id' => $target->value, 'version' => $version, 'definition' => $d,
            'reason' => $reason, 'basis_hash' => $basis, 'input_hash' => LedgerSchema::hash($input)];
    }

    public function review(?EntityId $id, int $version, ?EntityId $account, array $input, string $reason): array
    {
        $actor = $this->actor('staff', $account === null ? self::MANAGE : self::ASSIGN);
        return $this->transactions->run(function () use ($id, $version, $account, $input, $reason, $actor): array {
            $op = EntityId::generate();
            $p = $this->proposal($id, $version, $account, $input, $reason, $op);
            $target = new EntityId($p['id']);
            $this->audit->record($actor, 'attendance_budget.reviewed', $target);
            $this->actor('staff', $account === null ? self::MANAGE : self::ASSIGN, $actor);
            if (
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $target,
                    $version,
                    $account,
                    $input,
                    $reason,
                    $op
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => $p, 'operation_id' => $op->value,
                'review_token' => $this->proof->issue(
                    'attendance_budget',
                    $p['definition']['kind'],
                    $target,
                    $actor,
                    $op,
                    LedgerSchema::hash($p)
                )];
        });
    }

    public function confirm(
        EntityId $id,
        int $version,
        ?EntityId $account,
        array $input,
        string $reason,
        EntityId $op,
        string $token
    ): array {
        return $this->confirming($id, $version, $account, $input, $reason, $op, $token, false);
    }

    /**
     * Reads back a confirmed budget under the confirmation's own checks; records nothing.
     *
     * @throws RecordNotFoundException When the operation was never confirmed.
     */
    public function confirmed(
        EntityId $id,
        int $version,
        ?EntityId $account,
        array $input,
        string $reason,
        EntityId $op,
        string $token
    ): array {
        return $this->confirming($id, $version, $account, $input, $reason, $op, $token, true);
    }

    private function confirming(
        EntityId $id,
        int $version,
        ?EntityId $account,
        array $input,
        string $reason,
        EntityId $op,
        string $token,
        bool $replay,
    ): array {
        $actor = $this->actor('staff', $account === null ? self::MANAGE : self::ASSIGN);
        return $this->transactions->run(function () use (
            $id,
            $version,
            $account,
            $input,
            $reason,
            $op,
            $token,
            $actor,
            $replay
): array {
            $this->roles->lock();
            $scope = $account === null ? null : $this->scope($account, 'staff', $actor);
            if ($scope !== null) {
                $this->people->lockPerson(new EntityId($scope['person_id']));
            }
            $current = $this->ledger->load($id);
            foreach ($current['history'] ?? [] as $old) {
                if ($old['operation_id'] !== $op->value) {
                    continue;
                }
                $d = $old['definition'];
                if (
                    isset($d['need_review']) || array_key_exists('need_review', $input) ||
                    ($input['need_removed'] ?? false)
                ) {
                    $this->actor('staff', IsirService::READ, $actor);
                }
                if (
                    $old['version'] !== $version + 1 || $old['actor_id'] !== $actor->value ||
                    $old['reason'] !== $reason ||
                    $old['input_hash'] !== LedgerSchema::hash($input) ||
                    ($account === null ? $d['kind'] !== 'preset' :
                        ($d['kind'] !== 'student' || $d['account_id'] !== $account->value ||
                            $d['student_id'] !== $scope['student_id'] || $d['person_id'] !== $scope['person_id']))
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['id' => $id->value, 'version' => $version, 'definition' => $d, 'reason' => $reason,
                    'basis_hash' => $old['basis_hash'], 'input_hash' => $old['input_hash']];
                $this->proof->validate(
                    $token,
                    'attendance_budget',
                    $d['kind'],
                    $id,
                    $actor,
                    $op,
                    LedgerSchema::hash($p),
                    true
                );
                return ['id' => $id->value, 'version' => $old['version'], 'event_id' => $old['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Attendance budget confirmation not found.'));
            }
            if ($account === null) {
                $this->ledger->records->lockTerm(new EntityId($input['term_id']));
            } elseif ($input['active'] !== false) {
                $this->ledger->records->lockTerm(new EntityId($scope['term_id']));
            }
            $p = $this->proposal($id, $version, $account, $input, $reason, $op);
            $kind = $p['definition']['kind'];
            $this->proof->validate($token, 'attendance_budget', $kind, $id, $actor, $op, LedgerSchema::hash($p));
            $saved = $this->ledger->record(
                $id,
                $p['definition'],
                $version,
                $p['basis_hash'],
                $p['input_hash'],
                new EventContext($actor, $this->clock->now(), $op, reason: $reason)
            );
            $this->audit->record($actor, 'attendance_budget.recorded', $id);
            $this->actor('staff', $account === null ? self::MANAGE : self::ASSIGN, $actor);
            $this->proof->validate($token, 'attendance_budget', $kind, $id, $actor, $op, LedgerSchema::hash($p));
            [$definition, $basis] = $this->sources($account, $input, $actor);
            $now = $this->ledger->load($id);
            if (
                $now['version'] !== $saved['version'] || $basis !== $p['basis_hash'] ||
                LedgerSchema::hash($definition) !== LedgerSchema::hash($p['definition'])
            ) {
                throw new ConcurrentModificationException();
            }
            return $saved;
        });
    }

    private function authorizedRecord(
        EntityId $id,
        string $mode,
        EntityId $actor,
        ?HistoryReadBudget $budget = null
    ): array {
        $r = $this->ledger->load($id, $budget) ?? throw new RecordNotFoundException();
        $d = $r['definition'];
        if ($d['kind'] === 'student') {
            $scope = $this->scope(new EntityId($d['account_id']), $mode, $actor);
            if (
                $d['student_id'] !== $scope['student_id'] || $d['person_id'] !== $scope['person_id'] ||
                $d['term']['id'] !== $scope['term_id'] || $d['currency'] !== $scope['currency']
            ) {
                throw new CorruptHistoryException();
            }
            $budget ??= IsirCoordination::budget();
            $publications = [];
            foreach ($r['history'] as $item) {
                $definition = $item['definition'];
                if (isset($definition['need_review'])) {
                    $this->needSources->verify($definition['need_review'], $definition, $budget);
                }
                $source = $definition['preset'];
                $publications[$source['id']] ??= $this->ledger->load(
                    new EntityId($source['id']),
                    $budget
                ) ?? throw new CorruptHistoryException();
                $publication = $publications[$source['id']]['history'][$source['version'] - 1]
                ?? throw new CorruptHistoryException();
                if (
                    $publication['event_id'] !== $source['event_id'] ||
                    LedgerSchema::hash($publication['definition']) !== LedgerSchema::hash($source['definition'])
                ) {
                    throw new CorruptHistoryException();
                }
            }
        } elseif ($mode === 'owner') {
            throw new AccessDeniedException();
        }
        return $r;
    }

    private function output(array $r, string $mode, ?HistoryReadBudget $budget = null): array
    {
        $restricted = false;
        $hasNeed = isset($r['definition']['need_review']) || array_any(
            $r['history'],
            static fn(array $item): bool => isset($item['definition']['need_review'])
        );
        if ($mode === 'staff') {
            try {
                $actor = $this->access->authenticatedUserId();
                $canRead = $this->access->requirePermission(IsirService::READ)->value === $actor->value &&
                $this->roles->allows($actor->value, IsirService::READ);
            } catch (AccessDeniedException) {
                $canRead = false;
            }
            if (!$canRead) {
                $restricted = isset($r['definition']['need_review']);
                unset($r['definition']['need_review']);
                foreach ($r['history'] as &$item) {
                    unset($item['definition']['need_review']);
                }
                unset($item);
            }
        }
        $current = null;
        if (isset($r['definition']['need_review'])) {
            $d = $r['definition'];
            $current = $d['active'] && $this->needSources->current(
                $d['need_review'],
                $this->scope(new EntityId($d['account_id']), $mode, $this->access->authenticatedUserId()),
                $d,
                $budget
            );
        }
        if ($mode === 'staff') {
            if ($canRead && $hasNeed) {
                $this->actor('staff', IsirService::READ);
            }
            return $r + ['total_minor' => AttendanceCosts::total($r['definition']['costs']),
                ...($restricted ? ['need_restricted' => true] : []),
                ...($current === null ? [] : ['need_source_current' => $current])];
        }
        $safe = static function (array $item): array {
            $d = $item['definition'];
            return ['version' => $item['version'], 'recorded_at' => $item['recorded_at'],
                'name' => $d['name'], 'year' => $d['year'], 'term' => $d['term'], 'currency' => $d['currency'],
                'costs' => $d['costs'], 'active' => $d['active'], 'total_minor' => AttendanceCosts::total($d['costs']),
                ...(isset($d['need_review']) ? ['need_review' => TermNeed::visible($d['need_review'])] : [])];
        };
        $history = array_map($safe, $r['history']);
        return ['id' => $r['id'], 'account_id' => $r['definition']['account_id'],
            'current' => $history[count($history) - 1], 'history' => $history,
            ...($current === null ? [] : ['need_source_current' => $current])];
    }

    public function receipt(EntityId $id, ?EntityId $account, EntityId $operation): ?array
    {
        $duty = $account === null ? self::MANAGE : self::ASSIGN;
        $actor = $this->actor('staff', $duty);
        return $this->transactions->run(function () use ($id, $account, $operation, $actor, $duty): ?array {
            $this->roles->lock();
            $this->actor('staff', $duty, $actor);
            $budget = IsirCoordination::budget();
            $record = $this->authorizedRecord($id, 'staff', $actor, $budget);
            if (($record['definition']['account_id'] ?? null) !== $account?->value) {
                return null;
            }
            foreach ($record['history'] as $item) {
                if ($item['operation_id'] !== $operation->value || $item['actor_id'] !== $actor->value) {
                    continue;
                }
                $previous = $record['history'][$item['version'] - 2]['definition'] ?? [];
                $need = isset($item['definition']['need_review']) || isset($previous['need_review']);
                if ($need) {
                    $this->actor('staff', IsirService::READ, $actor);
                }
                $this->audit->record($actor, 'attendance_budget.receipt', $id);
                if ($record !== $this->authorizedRecord($id, 'staff', $actor, $budget)) {
                    throw new ConcurrentModificationException();
                }
                $events = $this->evidence->operationEvents($operation);
                if (
                    count($events ?? []) !== 1 || (string) $events[0]->event->eventId() !== $item['event_id'] ||
                    $events[0]->context->actor?->value !== $actor->value
                ) {
                    throw new CorruptHistoryException();
                }
                if ($need) {
                    $this->actor('staff', IsirService::READ, $actor);
                }
                $this->actor('staff', $duty, $actor);

                return [
                    'id' => $id->value,
                    'account_id' => $account?->value,
                    'operation_id' => $operation->value,
                    'version' => $item['version'],
                    'event_id' => $item['event_id'],
                ];
            }

            return null;
        });
    }

    public function show(EntityId $id, string $mode = 'staff'): array
    {
        $actor = $this->actor($mode);
        return $this->transactions->run(function () use ($id, $mode, $actor): array {
            $budget = IsirCoordination::budget();
            $r = $this->authorizedRecord($id, $mode, $actor, $budget);
            $this->audit->record($actor, 'attendance_budget.read', $id);
            $this->actor($mode, expected: $actor);
            if ($r !== $this->authorizedRecord($id, $mode, $actor, $budget)) {
                throw new ConcurrentModificationException();
            }
            $result = $this->output($r, $mode, $budget);
            $this->actor($mode, expected: $actor);
            return $result;
        });
    }

    public function index(
        ?EntityId $account = null,
        ?EntityId $after = null,
        string $mode = 'staff',
        bool $choices = false
    ): array {
        $actor = $this->actor($mode);
        if ($mode === 'owner' && $account === null) {
            throw new AccessDeniedException();
        }
        if ($choices && ($mode !== 'staff' || $account === null)) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use ($account, $after, $mode, $actor, $choices): array {
            $source = $account === null ? null : $this->scope($account, $mode, $actor);
            $kind = $account === null || $choices ? 'preset' : 'student';
            $rows = $this->ledger->records->page($kind, $account, $after);
            $next = count($rows) > 20 ? $rows[19]['id'] : null;
            $items = [];
            $budget = new HistoryReadBudget(maximumEvents: 2560, maximumBytes: 4194304, maximumMilliseconds: 2000);
            foreach ($rows as $row) {
                $r = $this->authorizedRecord(new EntityId($row['id']), $mode, $actor, $budget);
                if (
                    $r['definition']['kind'] !== $kind ||
                    ($kind === 'student' && $r['definition']['account_id'] !== $account->value) ||
                    ($choices && (!$r['definition']['active'] ||
                        $r['definition']['term']['id'] !== $source['term_id'] ||
                        $r['definition']['currency'] !== $source['currency']))
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = $this->output($r, $mode, $budget);
            }
            $subject = $account ?? $actor;
            $this->audit->record($actor, 'attendance_budget.list_read', $subject);
            $this->actor($mode, expected: $actor);
            if (
                $rows !== $this->ledger->records->page($kind, $account, $after) ||
                ($account !== null && $source !== $this->scope($account, $mode, $actor))
            ) {
                throw new ConcurrentModificationException();
            }
            foreach ($items as $item) {
                $now = $this->authorizedRecord(new EntityId($item['id']), $mode, $actor, $budget);
                if ($this->output($now, $mode, $budget) !== $item) {
                    throw new ConcurrentModificationException();
                }
            }
            $this->actor($mode, expected: $actor);
            return ['items' => array_slice($items, 0, 20), 'next_after' => $next,
                'after' => $after?->value, 'choices' => $choices,
                ...($mode === 'owner' ? ['account_id' => $account->value] : []),
                ...($mode === 'staff' && $source !== null ? self::budgetContext($source) : [])];
        });
    }

    public function needChoices(EntityId $account, string $kind, int $year, ?EntityId $after = null): array
    {
        $actor = $this->actor('staff', IsirService::READ);
        new \Domain\Aid\ValueObject\AwardYear($year);
        return $this->transactions->run(function () use ($account, $kind, $year, $after, $actor): array {
            $this->roles->lock();
            $scope = $this->scope($account, 'staff', $actor);
            $this->people->lockPerson(new EntityId($scope['person_id']));
            $read = fn(): array => $this->needSources->choices($kind, $scope, $year, $after);
            $result = $read();
            $this->audit->record($actor, 'attendance_budget.need_sources_read', $account);
            $this->actor('staff', IsirService::READ, $actor);
            if ($scope !== $this->scope($account, 'staff', $actor) || $result !== $read()) {
                throw new ConcurrentModificationException();
            }
            $this->actor('staff', IsirService::READ, $actor);
            return self::budgetContext($scope) + $result;
        });
    }

    public function terms(?EntityId $after = null): array
    {
        $actor = $this->actor('staff');
        return $this->transactions->run(function () use ($after, $actor): array {
            $rows = $this->ledger->records->terms($after);
            $this->audit->record($actor, 'attendance_budget.terms_read', $actor);
            $this->actor('staff', expected: $actor);
            if ($rows !== $this->ledger->records->terms($after)) {
                throw new ConcurrentModificationException();
            }
            return ['items' => array_slice($rows, 0, 20), 'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
        });
    }
}
