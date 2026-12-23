<?php

declare(strict_types=1);

namespace Domain\HumanResources\Service;

use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Audit\Repository\AuditTrail;
use Domain\HumanResources\Employee;
use Domain\HumanResources\EmployeePosition;
use Domain\HumanResources\ValueObject\{DefinitionRules, EmploymentFacts, PrimaryPosition, PrimaryPositionPlan};
use Domain\Person\ValueObject\ProfileFacts;
use Domain\Shared\EventSourcing\{CorruptHistoryException, HistoryReadBudget, HistoryReadLimitException};
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException};
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\{Clock, ReviewProof};
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** One independently reviewed pending change, resolved on reads in the institution's calendar. */
final readonly class PrimaryPositionSchedulingService
{
    private const string KIND = 'hr.primary-position-schedule';

    public function __construct(
        private TimesheetService $employment,
        private PrimaryPositionLedger $ledger,
        private PositionLedger $positions,
        private EmploymentDatesLedger $dates,
        private StudentAccess $access,
        private ReviewProof $proof,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:hr:manage');
        if (
            $this->access->requirePermission('sis:hr:primary')->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
            || ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function inputs(string $action, ?EntityId $position, ?int $positionVersion, ?string $on): void
    {
        if (
            !in_array($action, ['scheduled', 'cancelled'], true)
            || ($position === null) !== ($positionVersion === null)
            || ($action === 'cancelled' && ($position !== null || $on !== null))
        ) {
            DefinitionRules::invalid(
                'schedule',
                trans('Review the scheduled change and its exact appointment together.'),
            );
        }
        if ($action === 'scheduled') {
            if ($on === null) {
                DefinitionRules::invalid('effective_on', trans('Choose the future calendar date for this change.'));
            }
            EmployeePosition::date($on, 'effective_on');
        }
    }

    private function capture(
        EntityId $employee,
        EntityId $actor,
        ?EntityId $position,
        HistoryReadBudget $budget,
        ?array $fixedIds = null,
    ): array {
        $this->authorize($actor);
        $profile = $this->employment->employeeProfile($employee);
        $root = $this->ledger->inspect($employee, budget: $budget)['root'];
        $today = $this->clock->now()->format('Y-m-d');
        $current = $root->currentOn($today);
        $future = $root->futureOn($today);
        $ids = $fixedIds ?? array_values(array_unique(array_filter([
            $current->selection['id'] ?? null, $future['selection']['id'] ?? null, $position?->value,
        ])));
        sort($ids, SORT_STRING);
        $positions = [];
        foreach ($ids as $id) {
            $positions[$id] = $this->positions->verified($employee, new EntityId($id), $budget);
        }
        $dates = $this->dates->inspect($employee, budget: $budget)['root']->dates();
        $this->employment->recheckEmployee($profile->employee, $actor);
        $external = hash('sha256', json_encode([
            $profile->revision, EmploymentFacts::of($profile->employee), ProfileFacts::of($profile->person),
            $today, $dates->facts(), array_map(static fn(EmployeePosition $p): array => $p->facts(), $positions),
        ], JSON_THROW_ON_ERROR));
        $revision = hash('sha256', json_encode([$external, $root->operation(), $root->designation()->facts(),
            $current->facts(), $future], JSON_THROW_ON_ERROR));
        return ['root' => $root, 'today' => $today, 'current' => $current, 'future' => $future,
            'ids' => $ids, 'positions' => $positions, 'dates' => $dates,
            'external' => $external, 'revision' => $revision];
    }

    private function prepare(
        array $state,
        int $version,
        string $action,
        ?EntityId $position,
        ?int $positionVersion,
        ?string $on
    ): array {
        if ($state['root']->playhead() !== $version) {
            throw new ConcurrentModificationException();
        }
        if ($version >= 2000) {
            throw new HistoryReadLimitException();
        }
        if ($action === 'cancelled') {
            if ($state['future'] === null) {
                DefinitionRules::invalid('schedule', trans('There is no pending future change to cancel.'));
            }
            return ['selection' => $state['future']['selection'], 'effective_on' => $state['future']['effective_on']];
        }
        if ($on <= $state['today']) {
            DefinitionRules::invalid(
                'effective_on',
                trans('Choose a date after today. Use the current designation for today.'),
            );
        }
        $selection = null;
        if ($position !== null) {
            $p = $state['positions'][$position->value] ?? throw new CorruptHistoryException();
            if ($p->version !== $positionVersion) {
                throw new ConcurrentModificationException();
            }
            if (
                $p->voided || $p->from > $on || ($p->through !== null && $p->through < $on)
                || ($state['dates']->version !== 0 && !$state['dates']->covers($on, $on))
            ) {
                DefinitionRules::invalid(
                    'position_id',
                    trans('Choose a valid appointment and employment period covering that date.'),
                );
            }
            $selection = PrimaryPosition::selection($p);
        }
        if (
            $selection === $state['current']->selection
            || ($state['future'] !== null && $selection === $state['future']['selection']
                && $on === $state['future']['effective_on'])
        ) {
            DefinitionRules::invalid(
                'schedule',
                trans('Choose a different future change, or cancel the pending change explicitly.'),
            );
        }
        return ['selection' => $selection, 'effective_on' => $on];
    }

    public function review(
        EntityId $employee,
        EntityId $operation,
        int $version,
        string $action,
        ?EntityId $position,
        ?int $positionVersion,
        ?string $effectiveOn,
        #[\SensitiveParameter] string $reason
    ): array {
        $actor = $this->authorize();
        $this->inputs($action, $position, $positionVersion, $effectiveOn);
        $reason = DefinitionRules::reason($reason);
        $intent = PrimaryPositionPlan::intent(
            $employee,
            $actor,
            $version,
            $action,
            $position,
            $positionVersion,
            $effectiveOn,
            $reason
        );
        return $this->employment->maintainEmployee($employee, function (
            Employee $parent,
            EntityId $lockedActor
        ) use (
            $employee,
            $operation,
            $version,
            $action,
            $position,
            $positionVersion,
            $effectiveOn,
            $reason,
            $actor,
            $intent,
        ): array {
            if ($lockedActor->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
            $state = $this->capture($employee, $actor, $position, $budget);
            $proposal = $this->prepare($state, $version, $action, $position, $positionVersion, $effectiveOn);
            $revision = hash('sha256', $intent . ':' . $state['revision']);
            $token = $this->proof->issue(self::KIND, $action, $employee, $actor, $operation, $revision);
            $this->audit->record($actor, 'employee.primary_schedule.reviewed', $employee);
            $after = $this->capture($employee, $actor, $position, $budget, $state['ids']);
            if ($state['revision'] !== $after['revision']) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate($token, self::KIND, $action, $employee, $actor, $operation, $revision);
            return ['employee_id' => $employee->value, 'operation_id' => $operation->value,
                'review_token' => $token, 'action' => $action,
                'current' => $state['current']->selection, 'previous' => $state['future'] === null ? null
                    : ['selection' => $state['future']['selection'],
                        'effective_on' => $state['future']['effective_on']],
                'selection' => $proposal['selection'], 'effective_on' => $proposal['effective_on'],
                'reason' => $reason];
        });
    }

    public function confirm(
        EntityId $employee,
        EntityId $operation,
        int $version,
        string $action,
        ?EntityId $position,
        ?int $positionVersion,
        ?string $effectiveOn,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirming(
            $employee,
            $operation,
            $version,
            $action,
            $position,
            $positionVersion,
            $effectiveOn,
            $reason,
            $token,
            false
        );
    }

    /** Read back an accepted schedule without recording a new one. */
    public function confirmed(
        EntityId $employee,
        EntityId $operation,
        int $version,
        string $action,
        ?EntityId $position,
        ?int $positionVersion,
        ?string $effectiveOn,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirming(
            $employee,
            $operation,
            $version,
            $action,
            $position,
            $positionVersion,
            $effectiveOn,
            $reason,
            $token,
            true
        );
    }

    private function confirming(
        EntityId $employee,
        EntityId $operation,
        int $version,
        string $action,
        ?EntityId $position,
        ?int $positionVersion,
        ?string $effectiveOn,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
        bool $replay
    ): array {
        $actor = $this->authorize();
        $this->inputs($action, $position, $positionVersion, $effectiveOn);
        $reason = DefinitionRules::reason($reason);
        $intent = PrimaryPositionPlan::intent(
            $employee,
            $actor,
            $version,
            $action,
            $position,
            $positionVersion,
            $effectiveOn,
            $reason
        );
        return $this->employment->maintainEmployee($employee, function (
            Employee $parent,
            EntityId $lockedActor
        ) use (
            $employee,
            $operation,
            $version,
            $action,
            $position,
            $positionVersion,
            $effectiveOn,
            $reason,
            $token,
            $actor,
            $intent,
            $replay,
        ): array {
            $this->authorize($actor);
            if ($lockedActor->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
            $state = $this->capture($employee, $actor, $position, $budget);
            $receipt = $state['root']->planReceipt($operation);
            if ($receipt !== null) {
                $data = $receipt['data'];
                if ($receipt['actor']->value !== $actor->value || $data['intent'] !== $intent) {
                    throw new AccessDeniedException();
                }
                $this->proof->validate(
                    $token,
                    self::KIND,
                    $action,
                    $employee,
                    $actor,
                    $operation,
                    $data['review_revision'],
                    accepted: true
                );
                $this->audit->record($actor, 'employee.primary_schedule.receipt_read', $employee);
                $after = $this->capture($employee, $actor, $position, $budget, $state['ids']);
                if ($state['revision'] !== $after['revision']) {
                    throw new ConcurrentModificationException();
                }
                return $this->receipt($data);
            }
            if ($replay) {
                throw new RecordNotFoundException('The primary position schedule was not recorded.');
            }
            $proposal = $this->prepare($state, $version, $action, $position, $positionVersion, $effectiveOn);
            $revision = hash('sha256', $intent . ':' . $state['revision']);
            $this->proof->validate($token, self::KIND, $action, $employee, $actor, $operation, $revision);
            $data = ['operation_id' => $operation->value, 'previous_operation_id' => $state['root']->operation(),
                'employee_id' => $employee->value, 'version' => $version + 1, 'action' => $action,
                'recorded_on' => $state['today'], 'effective_on' => $proposal['effective_on'],
                'selection' => $proposal['selection'],
                'replaces_operation_id' => $state['future']['operation_id'] ?? null,
                'source_revision' => $state['revision'], 'review_revision' => $revision, 'intent' => $intent];
            $this->ledger->plan($state['root'], $data, $actor, $reason);
            $this->audit->record($actor, 'employee.primary_schedule.recorded', $employee);
            $after = $this->capture($employee, $actor, $position, $budget, $state['ids']);
            if (
                $state['external'] !== $after['external']
                || $state['root']->designation()->facts() !== $after['root']->designation()->facts()
                || $state['root']->futureOn($state['today']) !== $after['root']->futureOn($after['today'])
                || $after['root']->operation() !== $operation->value
            ) {
                throw new ConcurrentModificationException();
            }
            $saved = $after['root']->planReceipt($operation) ?? throw new CorruptHistoryException();
            if ($saved['data']['intent'] !== $intent || $saved['data']['review_revision'] !== $revision) {
                throw new CorruptHistoryException();
            }
            $this->proof->validate($token, self::KIND, $action, $employee, $actor, $operation, $revision);
            return $this->receipt($saved['data']);
        });
    }

    private function receipt(array $data): array
    {
        return ['status' => 'saved', 'employee_id' => $data['employee_id'],
            'operation_id' => $data['operation_id'], 'version' => $data['version'],
            'action' => $data['action'], 'effective_on' => $data['effective_on']];
    }
}
