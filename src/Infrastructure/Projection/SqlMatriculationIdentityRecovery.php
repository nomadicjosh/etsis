<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Matriculation;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Service\AdmissionDecisionLedger;
use Domain\Admissions\ValueObject\AdmissionDecisionId;
use Domain\Admissions\ValueObject\MatriculationId;
use Domain\Communications\Service\MessageCipher;
use Domain\Student\Service\StudentCatalogService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Domain\Student\ValueObject\StudentActivityId;
use Domain\Student\ValueObject\StudentPrimaryProgramId;
use Domain\Student\ValueObject\StudentProgramStatusId;
use InvalidArgumentException;

final readonly class SqlMatriculationIdentityRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private AdmissionsRepository $applications,
        private AdmissionDecisionLedger $ledger,
        private AccessRepository $roles,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
        private MessageCipher $cipher,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $application, bool $apply, int $limit, EntityId ...$independent): string
    {
        if ($limit < 1 || $limit > 2000 || count($independent) > 16) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($application, $apply, $window, $budget, $independent): string {
            $id = $application->value;
            if ($apply) {
                $this->roles->lock();
            }
            $route = $this->evidence->row('sis_applications', $id);
            if ($route === null) {
                return 'not_found';
            }
            $person = new EntityId($route['person_id']);
            if ($apply) {
                $this->applications->lockPerson($person);
                $this->applications->lockApplication($application);
            }
            $streams = [
                'admission_decision' => new StreamReference(new AdmissionDecisionId($id), 'admission_decision'),
                'matriculation' => new StreamReference(new MatriculationId($id), 'matriculation'),
            ];
            $anchors = array_map($this->anchor(...), $streams);
            if ($anchors['matriculation'] === null) {
                return 'unrecorded';
            }
            $stream = $streams['matriculation'];
            $page = $budget->page($this->history, $stream);
            if ($page->nextCursor !== null || count($page->events) !== 1 || $page->throughVersion !== 1) {
                throw new CorruptHistoryException();
            }
            $stored = $page->events[0];
            $root = Matriculation::root($stream->aggregateId);
            $root->acceptHistorical($stored->event);
            $facts = $root->facts() ?? throw new CorruptHistoryException();
            if (
                $route['status'] !== 'matriculated' || $facts['person_id'] !== $person->value ||
                $stored->operation?->value !== $facts['decision_id'] ||
                $stored->context->correlation?->value !== $facts['decision_id'] ||
                $stored->context->origin !== 'command' || $stored->context->actor === null ||
                $stored->context->effectiveAt === null
            ) {
                throw new CorruptHistoryException();
            }

            $student = $facts['student_id'];
            $pursuit = $facts['assignment_id'];
            $beforeStudent = $this->evidence->row('sis_students', $student);
            if ($apply && $beforeStudent !== null) {
                $this->sql->lock('sis_students', $student, 'id');
            }
            $beforePursuit = $this->evidence->row('sis_student_programs', $pursuit);
            $references = $this->references($facts);
            $this->assertClaims($facts);
            $this->assertRecoverable($facts, $beforeStudent, $beforePursuit);
            $receipts = $openingAnchors = $receivingRows = $receivingPlans = $receivingCatalogs = $cohortChanges = [];
            $activityState = $this->activity($stored, $facts, $budget, $openingAnchors, $receipts);
            $primaryState = $this->primary($stored, $facts, $budget, $openingAnchors, $receipts);
            $pursuitState = $this->pursuit(
                $stored,
                $facts,
                $budget,
                $openingAnchors,
                $receipts,
                $receivingRows,
                $receivingPlans,
                $receivingCatalogs,
                $cohortChanges,
            );
            $selection = $primaryState->selection() ?? throw new CorruptHistoryException();
            $selectedId = $selection['assignment_id'];
            $selected = $selectedId === $pursuit
                ? $pursuitState->facts()
                : ($receivingPlans[$selectedId]['sis_student_programs']['wanted'] ?? $receivingRows[$selectedId] ?? null);
            if ($selected === null && !array_key_exists($selectedId, $receivingRows)) {
                $selected = $this->independentPursuit(
                    $selectedId,
                    $facts,
                    $budget,
                    $openingAnchors,
                    $receipts,
                    $receivingRows,
                    $receivingPlans,
                    $receivingCatalogs,
                    $cohortChanges,
                );
            }
            if (
                $selected === null || ($beforeStudent === null && $selected['status'] !== 'active') ||
                $selected['student_id'] !== $student || $selected['program_id'] !== $selection['program_id'] ||
                $selected['entry_term_id'] !== $selection['entry_term_id']
            ) {
                throw new CorruptHistoryException();
            }
            foreach ($independent as $candidate) {
                if ($candidate->value === $pursuit || array_key_exists($candidate->value, $receivingRows)) {
                    continue;
                }
                $this->independentPursuit(
                    $candidate->value,
                    $facts,
                    $budget,
                    $openingAnchors,
                    $receipts,
                    $receivingRows,
                    $receivingPlans,
                    $receivingCatalogs,
                    $cohortChanges,
                );
            }
            $routes = [];
            foreach (
                [$pursuitState->facts(), ...array_map(
                    static fn (array $plan): array => $plan['sis_student_programs']['wanted'],
                    $receivingPlans,
                )] as $assignment
            ) {
                $routeKey = $assignment['program_id'] . ':' . $assignment['entry_term_id'];
                if (isset($routes[$routeKey])) {
                    throw new CorruptHistoryException();
                }
                $routes[$routeKey] = true;
            }
            $check = $this->ledger->inspect(
                $this->applications->application($application),
                $budget,
                static function (StoredEvent $event, string $type) use (&$receipts, $anchors): void {
                    $anchor = $anchors[$type] ?? throw new CorruptHistoryException();
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
                },
            );
            if (
                $check['matriculation_position'] !== 1 ||
                $check['decision_position'] !== (int) ($anchors['admission_decision']['version'] ?? 0)
            ) {
                throw new CorruptHistoryException();
            }

            $binding = $this->planCohort($pursuitState, $budget, $openingAnchors, $receipts, $receivingCatalogs);
            $changePlans = [];
            foreach ($cohortChanges as [$identity, $change]) {
                $changePlans[] = $this->planCohortChange($identity, $change, $budget, $openingAnchors, $receipts, $apply);
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $plan = [];
            $wantedStudent = [
                'active' => (int) $activityState->active(),
                'primary_program_id' => $selection['program_id'],
            ] + ($beforeStudent ?? [
                'id' => $student, 'person_id' => $person->value, 'entry_term_id' => $facts['entry_term_id'],
            ]);
            $wantedPursuit = ['status' => $pursuitState->facts()['status']] + ($beforePursuit ?? $pursuitState->facts());
            $activeClaimsToCheck = [];
            $pursuitRepairs = [
                ['before' => $beforePursuit, 'wanted' => $wantedPursuit],
                ...array_map(static fn (array $plan): array => $plan['sis_student_programs'], $receivingPlans),
            ];
            foreach ($pursuitRepairs as $item) {
                if ($item['wanted']['status'] === 'active' && ($item['before']['status'] ?? null) !== 'active') {
                    $activeClaimsToCheck[] = $item['wanted'];
                }
            }
            if (
                $selected['status'] === 'active' &&
                ($beforeStudent['primary_program_id'] ?? null) !== $selection['program_id']
            ) {
                $activeClaimsToCheck[] = $selected;
            }
            $this->assertActiveClaims($activeClaimsToCheck, $pursuitRepairs);
            $plan['sis_students'] = ['before' => $beforeStudent, 'wanted' => $wantedStudent];
            $plan['sis_student_activity'] = [
                'before' => $this->evidence->row('sis_student_activity', $student),
                'wanted' => ['id' => $student] + $activityState->marker(),
            ];
            $plan['sis_primary_program_streams'] = [
                'before' => $this->evidence->row('sis_primary_program_streams', $student),
                'wanted' => [
                    'id' => $student, 'assignment_id' => $selection['assignment_id'],
                    'stream_version' => $primaryState->playhead(), 'last_decision_id' => $primaryState->decision(),
                ],
            ];
            $plan['sis_student_programs'] = ['before' => $beforePursuit, 'wanted' => $wantedPursuit];
            $plan['sis_program_status_streams'] = [
                'before' => $this->evidence->row('sis_program_status_streams', $pursuit),
                'wanted' => [
                    'id' => $pursuit, 'student_id' => $student,
                    'stream_version' => $pursuitState->playhead(), 'last_decision_id' => $pursuitState->decision(),
                ],
            ];
            if ($binding !== null) {
                $plan['sis_student_catalogs'] = $binding;
            }
            $this->assertRecoverable($facts, $beforeStudent, $beforePursuit);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($plan) || $receivingPlans !== [];
            foreach ($changePlans as [, $wanted]) {
                $changed = $changed || $wanted !== null;
            }
            if ($apply) {
                $repair->apply($plan);
                foreach ($receivingPlans as $receivingPlan) {
                    $repair->apply($receivingPlan);
                }
                foreach ($changePlans as [$before, $wanted]) {
                    if ($wanted !== null) {
                        $repair->apply(['sis_student_catalog_changes' => ['before' => $before, 'wanted' => $wanted]]);
                    }
                }
            }
            $afterStudent = $this->evidence->row('sis_students', $student);
            $afterPursuit = $this->evidence->row('sis_student_programs', $pursuit);
            $this->assertClaims($facts);
            $this->assertActiveClaims($activeClaimsToCheck, $pursuitRepairs);
            foreach ($receivingRows as $receiving => $row) {
                $expected = $apply && isset($receivingPlans[$receiving])
                    ? $receivingPlans[$receiving]['sis_student_programs']['wanted'] : $row;
                if ($this->evidence->row('sis_student_programs', $receiving) != $expected) {
                    throw new ConcurrentModificationException();
                }
            }
            foreach ($receivingCatalogs as [$selection, $program, $snapshot, $bindingPlan]) {
                $rows = $this->sql->rows('sis_student_catalogs', [
                    'assignment_id' => $bindingPlan['wanted']['assignment_id'],
                ], 2);
                if (
                    $this->catalog($selection, $program) !== $snapshot || count($rows) > 1 ||
                    ($apply && $repair->changed([['before' => $rows[0] ?? null, 'wanted' => $bindingPlan['wanted']]])) ||
                    (!$apply && ($rows[0] ?? null) !== $bindingPlan['before'])
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            foreach ($changePlans as [$before, $wanted]) {
                $changeId = ($wanted ?? $before)['id'];
                $expected = $apply && $wanted !== null ? $wanted : $before;
                if ($this->evidence->row('sis_student_catalog_changes', $changeId) != $expected) {
                    throw new ConcurrentModificationException();
                }
            }
            foreach ($openingAnchors as [$source, $anchor]) {
                if ($this->evidence->anchor($source) !== $anchor) {
                    throw new ConcurrentModificationException();
                }
            }
            if (
                ($apply && $repair->changed([
                    ['before' => $afterStudent, 'wanted' => $wantedStudent],
                    ['before' => $afterPursuit, 'wanted' => $wantedPursuit],
                ])) ||
                (!$apply && ($afterStudent !== $beforeStudent || $afterPursuit !== $beforePursuit)) ||
                $this->evidence->row('sis_applications', $id) !== $route ||
                $this->references($facts) !== $references ||
                array_map($this->anchor(...), $streams) !== $anchors ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return !$changed ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    private function assertRecoverable(array $facts, ?array $student, ?array $pursuit): void
    {
        if (
            ($student !== null && ($student['person_id'] !== $facts['person_id'] ||
                $student['entry_term_id'] !== $facts['entry_term_id'])) ||
            ($pursuit !== null && ($pursuit['student_id'] !== $facts['student_id'] ||
                $pursuit['program_id'] !== $facts['program_id'] || $pursuit['entry_term_id'] !== $facts['entry_term_id']))
        ) {
            throw new CorruptHistoryException();
        }
        if ($student === null && $this->sql->rows('sis_student_programs', ['student_id' => $facts['student_id']], 1) !== []) {
            throw new CorruptHistoryException();
        }
    }

    private function primary(
        StoredEvent $matriculation,
        array $facts,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
    ): \Domain\Student\StudentPrimaryProgram {
        $stream = new StreamReference(new StudentPrimaryProgramId($facts['student_id']), 'student_primary_program');
        $anchor = $this->evidence->anchor($stream);
        $root = \Domain\Student\StudentPrimaryProgram::root($stream->aggregateId);
        $selection = array_intersect_key($facts, array_flip(['assignment_id', 'program_id', 'entry_term_id']));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $payload = $event->payload();
                if (
                    $stored->operation?->value !== $payload['decision_id'] ||
                    $stored->context->origin !== 'command' ||
                    ($event->playhead() === 1 && (
                        !$event instanceof \Domain\Student\Event\PrimaryProgramWasEstablished ||
                        $payload['application_id'] !== $facts['application_id'] ||
                        array_intersect_key($payload['selection'], $selection) != $selection ||
                        $stored->context->correlation?->value !== $matriculation->operation?->value ||
                        $stored->context->actor?->value !== $matriculation->context->actor?->value
                    ))
                ) {
                    throw new CorruptHistoryException();
                }
                $root->acceptHistorical($event);
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if (
            $root->playhead() !== (int) $anchor['version'] || $root->person() !== $facts['person_id'] ||
            $root->entryTerm() !== $facts['entry_term_id'] ||
            $root->selection() === null
        ) {
            throw new CorruptHistoryException();
        }
        $anchors[] = [$stream, $anchor];
        return $root;
    }

    private function activity(
        StoredEvent $matriculation,
        array $facts,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
    ): \Domain\Student\StudentActivity {
        $stream = new StreamReference(new StudentActivityId($facts['student_id']), 'student_activity');
        $anchor = $this->evidence->anchor($stream);
        $root = \Domain\Student\StudentActivity::root($stream->aggregateId);
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $payload = $event->payload();
                if (
                    $stored->operation?->value !== $payload['decision_id'] ||
                    $stored->context->origin !== 'command' ||
                    ($event->playhead() === 1 && (
                        !$event instanceof \Domain\Student\Event\StudentActivityWasStarted ||
                        $payload['person_id'] !== $facts['person_id'] ||
                        $payload['application_id'] !== $facts['application_id'] || $payload['active'] !== true ||
                        $stored->context->correlation?->value !== $matriculation->operation?->value ||
                        $stored->context->actor?->value !== $matriculation->context->actor?->value
                    ))
                ) {
                    throw new CorruptHistoryException();
                }
                $root->acceptHistorical($event);
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($root->playhead() !== (int) $anchor['version'] || $root->active() === null) {
            throw new CorruptHistoryException();
        }
        $anchors[] = [$stream, $anchor];
        return $root;
    }

    private function pursuit(
        StoredEvent $matriculation,
        array $facts,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
        array &$receivingRows,
        array &$receivingPlans,
        array &$receivingCatalogs,
        array &$cohortChanges,
        int $replacementDepth = 0,
    ): \Domain\Student\StudentProgramStatus {
        $stream = new StreamReference(new StudentProgramStatusId($facts['assignment_id']), 'student_program_status');
        $anchor = $this->evidence->anchor($stream);
        $root = \Domain\Student\StudentProgramStatus::root($stream->aggregateId);
        $identity = [
            'id' => $facts['assignment_id'], 'student_id' => $facts['student_id'],
            'program_id' => $facts['program_id'], 'entry_term_id' => $facts['entry_term_id'],
        ];
        $cursor = null;
        $closures = [];
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $payload = $event->payload();
                if (
                    $stored->operation?->value !== $payload['decision_id'] ||
                    $stored->context->origin !== 'command' ||
                    ($event->playhead() > 1 && !$event instanceof \Domain\Student\Event\StudentProgramStatusWasChanged &&
                        !$event instanceof \Domain\Student\Event\StudentCohortWasChanged &&
                        !$event instanceof \Domain\Student\Event\StudentProgramWasReplaced) ||
                    ($event->playhead() === 1 && (
                        !$event instanceof \Domain\Student\Event\StudentProgramWasAssigned ||
                        $payload['assignment'] != $identity + ['status' => 'active'] ||
                        $stored->context->correlation?->value !== $matriculation->operation?->value ||
                        $stored->context->actor?->value !== $matriculation->context->actor?->value
                    ))
                ) {
                    throw new CorruptHistoryException();
                }
                if ($event instanceof \Domain\Student\Event\StudentProgramWasReplaced) {
                    if ($replacementDepth >= 16) {
                        throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
                    }
                    $this->verifyReplacement(
                        $stored,
                        $facts['student_id'],
                        $facts['person_id'],
                        $budget,
                        $anchors,
                        $receipts,
                        $receivingRows,
                        $receivingPlans,
                        $receivingCatalogs,
                        $cohortChanges,
                        $replacementDepth + 1,
                    );
                }
                if ($event instanceof \Domain\Student\Event\StudentProgramStatusWasChanged && $payload['status'] === 'closed') {
                    $closures[$payload['decision_id']] = $stored;
                }
                $root->acceptHistorical($event);
                if ($event instanceof \Domain\Student\Event\StudentCohortWasChanged) {
                    $cohortChanges[] = [$identity, $stored];
                }
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if (
            $root->playhead() !== (int) $anchor['version'] ||
            array_intersect_key($root->facts() ?? [], $identity) != $identity
        ) {
            throw new CorruptHistoryException();
        }
        $this->verifyGraduation($facts, $root->facts()['status'], $closures, $budget, $anchors, $receipts);
        $anchors[] = [$stream, $anchor];
        return $root;
    }

    private function verifyReplacement(
        StoredEvent $replacement,
        string $student,
        string $person,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
        array &$receivingRows,
        array &$receivingPlans,
        array &$receivingCatalogs,
        array &$cohortChanges,
        int $replacementDepth,
    ): void {
        $receiving = $replacement->event->payload()['replacement_assignment_id'];
        $row = $this->evidence->row('sis_student_programs', $receiving);
        if (
            array_key_exists($receiving, $receivingRows) ||
            ($row !== null && $row['student_id'] !== $student) || $replacement->operation === null
        ) {
            throw new CorruptHistoryException();
        }
        $receivingRows[$receiving] = $row;
        $assigned = $this->replacementCompanion(
            new StreamReference(new StudentProgramStatusId($receiving), 'student_program_status'),
            new EntityId($receiving),
            $replacement,
            $budget,
            $anchors,
            $receipts,
        );
        $selected = $this->replacementCompanion(
            new StreamReference(new StudentPrimaryProgramId($student), 'student_primary_program'),
            \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion($replacement->operation, 'program.change.primary'),
            $replacement,
            $budget,
            $anchors,
            $receipts,
        );
        $assignment = $assigned->payload()['assignment'] ?? [];
        $route = array_intersect_key($row ?? $assignment, ['program_id' => true, 'entry_term_id' => true]);
        if (
            !$assigned instanceof \Domain\Student\Event\StudentProgramWasAssigned || $assigned->playhead() !== 1 ||
            $assigned->payload()['assignment'] != $route + ['id' => $receiving, 'student_id' => $student, 'status' => 'active'] ||
            !$selected instanceof \Domain\Student\Event\PrimaryProgramWasSelected ||
            array_intersect_key($selected->payload()['selection'], $route + ['assignment_id' => $receiving])
                != $route + ['assignment_id' => $receiving]
        ) {
            throw new CorruptHistoryException();
        }

        // The full receiving-stream replay registers the opening receipt again.
        unset($receipts[$receiving]);
        $state = $this->pursuit(
            $replacement,
            ['assignment_id' => $receiving, 'student_id' => $student, 'person_id' => $person] + $route,
            $budget,
            $anchors,
            $receipts,
            $receivingRows,
            $receivingPlans,
            $receivingCatalogs,
            $cohortChanges,
            $replacementDepth,
        );
        $this->planRelatedPursuit($state, $row, $budget, $anchors, $receipts, $receivingPlans, $receivingCatalogs);
    }

    private function independentPursuit(
        string $id,
        array $facts,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
        array &$receivingRows,
        array &$receivingPlans,
        array &$receivingCatalogs,
        array &$cohortChanges,
    ): array {
        $source = new StreamReference(new StudentProgramStatusId($id), 'student_program_status');
        $opening = $budget->page($this->history, $source, limit: 1)->events[0] ?? throw new CorruptHistoryException();
        $assignment = $opening->event->payload()['assignment'] ?? [];
        if (
            !$opening->event instanceof \Domain\Student\Event\StudentProgramWasAssigned ||
            $opening->operation?->value !== $id || $opening->context->correlation?->value !== $id ||
            ($assignment['student_id'] ?? null) !== $facts['student_id']
        ) {
            throw new CorruptHistoryException();
        }
        $row = $this->evidence->row('sis_student_programs', $id);
        $receivingRows[$id] = $row;
        $state = $this->pursuit(
            $opening,
            [
                'assignment_id' => $id, 'student_id' => $facts['student_id'], 'person_id' => $facts['person_id'],
                'program_id' => $assignment['program_id'], 'entry_term_id' => $assignment['entry_term_id'],
            ],
            $budget,
            $anchors,
            $receipts,
            $receivingRows,
            $receivingPlans,
            $receivingCatalogs,
            $cohortChanges,
        );
        $this->planRelatedPursuit($state, $row, $budget, $anchors, $receipts, $receivingPlans, $receivingCatalogs);
        return $state->facts();
    }

    private function planRelatedPursuit(
        \Domain\Student\StudentProgramStatus $state,
        ?array $row,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
        array &$receivingPlans,
        array &$receivingCatalogs,
    ): void {
        $facts = $state->facts();
        $id = $facts['id'];
        $student = $facts['student_id'];
        $route = array_intersect_key($facts, ['program_id' => true, 'entry_term_id' => true]);
        $wanted = $facts;
        if ($row !== null) {
            $wanted = ['status' => $facts['status']] + $row;
            if ($wanted != $facts) {
                throw new CorruptHistoryException();
            }
        }
        $plan = [
            'sis_student_programs' => ['before' => $row, 'wanted' => $wanted],
            'sis_program_status_streams' => [
                'before' => $this->evidence->row('sis_program_status_streams', $id),
                'wanted' => [
                    'id' => $id, 'student_id' => $student, 'stream_version' => $state->playhead(),
                    'last_decision_id' => $state->decision(),
                ],
            ],
        ];
        if ($row === null && $this->sql->rows('sis_student_programs', ['student_id' => $student] + $route, 1) !== []) {
            throw new CorruptHistoryException();
        }
        $binding = $this->planCohort($state, $budget, $anchors, $receipts, $receivingCatalogs);
        if ($binding !== null) {
            $plan['sis_student_catalogs'] = $binding;
        }
        if (new SqlProjectionRowRepair($this->sql, $this->evidence)->changed($plan)) {
            $receivingPlans[$id] = $plan;
        }
    }

    private function planCohort(
        \Domain\Student\StudentProgramStatus $state,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
        array &$catalogs,
    ): ?array {
        $cohort = $state->cohort() ?? $state->assignmentSource()['cohort'];
        if ($cohort === null) {
            return null;
        }
        $facts = $state->facts();
        $key = ['assignment_id' => $facts['id']];
        $rows = $this->sql->rows('sis_student_catalogs', $key, 2);
        $before = $rows[0] ?? null;
        $version = $state->cohortVersion();
        if (
            count($rows) > 1 ||
            ($version === null && (
                (int) ($before['version'] ?? 0) > 0 ||
                $this->sql->rows('sis_student_catalog_changes', $key, 1) !== []
            ))
        ) {
            throw new CorruptHistoryException();
        }
        $program = $facts['program_id'];
        if ($version !== null) {
            $this->verifyCatalogPublication($cohort, new EntityId($program), $budget, $anchors, $receipts);
        }
        $plan = ['before' => $before, 'wanted' => [
            'id' => $before['id'] ?? EntityId::generate()->value,
            'catalog_id' => $cohort['catalog_id'],
            'version' => $version ?? 0,
        ] + $key];
        $catalogs[] = [$cohort, $program, $this->catalog($cohort, $program), $plan];
        return $plan;
    }

    private function planCohortChange(
        array $identity,
        StoredEvent $change,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
        bool $apply,
    ): array {
        $payload = $change->event->payload();
        $context = $change->context;
        $id = $payload['decision_id'];
        $before = $this->evidence->row('sis_student_catalog_changes', $id);
        $wanted = [
            'id' => $id,
            'assignment_id' => $identity['id'],
            'actor_id' => $context->actor?->value ?? throw new CorruptHistoryException(),
            'previous_catalog_id' => $payload['previous_catalog']['catalog_id'] ?? null,
            'catalog_id' => $payload['catalog']['catalog_id'],
            'created_at' => $context->effectiveAt?->format(DATE_ATOM) ?? throw new CorruptHistoryException(),
        ];
        if ($before !== null && $before['assignment_id'] !== $identity['id']) {
            throw new CorruptHistoryException();
        }
        $version = $this->verifyCatalogPublication(
            $payload['catalog'],
            new EntityId($identity['program_id']),
            $budget,
            $anchors,
            $receipts,
        );
        $reason = $context->reason ?? throw new CorruptHistoryException();
        $details = [
            'version' => $payload['previous_binding_version'],
            'note' => $reason,
            'review_revision' => StudentCatalogService::revision([
                'student_id' => $identity['student_id'],
                'assignment_id' => $identity['id'],
                'status' => 'active',
                'entry_term_id' => $identity['entry_term_id'],
                'stream_version' => $change->event->playhead() - 1,
                'binding_version' => $payload['previous_binding_version'],
                'before' => $payload['previous_catalog'],
                'after' => $payload['catalog'],
                'publication_version' => $version,
                'earlier_history_unknown' => $payload['earlier_history_unknown'],
                'reason' => $reason,
            ]),
        ];
        $sealed = $before['encrypted_note'] ?? null;
        $stored = null;
        if (is_string($sealed)) {
            try {
                $stored = json_decode($this->cipher->open($sealed), true, 16, JSON_THROW_ON_ERROR);
            } catch (\Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException | \JsonException) {
                // The protected journal supplies the replacement.
            }
        }
        if ($stored === $details && $before !== null && array_intersect_key($before, $wanted) == $wanted) {
            return [$before, null];
        }
        $wanted['encrypted_note'] = $apply ? $this->cipher->seal(json_encode($details, JSON_THROW_ON_ERROR)) : null;
        return [$before, $wanted];
    }

    private function replacementCompanion(
        StreamReference $stream,
        EntityId $operation,
        StoredEvent $replacement,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
    ): \Codefy\Domain\EventSourcing\DomainEvent {
        $anchor = $this->evidence->anchor($stream);
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                if ($stored->operation?->value !== $operation->value) {
                    continue;
                }
                if (
                    ($stored->event->payload()['decision_id'] ?? null) !== $operation->value ||
                    $stored->context->origin !== 'command' ||
                    $stored->context->actor?->value !== $replacement->context->actor?->value ||
                    $stored->context->correlation?->value !== $replacement->operation->value
                ) {
                    throw new CorruptHistoryException();
                }
                $anchors[] = [$stream, $anchor];
                if (!isset($receipts[$operation->value])) {
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                return $stored->event;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        throw new CorruptHistoryException();
    }

    private function verifyCatalogPublication(
        array $cohort,
        EntityId $program,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
    ): int {
        $catalog = new EntityId($cohort['catalog_id']);
        $stream = new StreamReference(
            new \Domain\Catalog\ValueObject\ProgramPublicationId($program->value),
            'program_publication'
        );
        $anchor = $this->evidence->anchor($stream);
        [$release] = $this->catalog($cohort, $program->value);
        $reader = new \Domain\Catalog\Service\PublishedProgramReader(
            $this->history,
            new \Infrastructure\Persistence\Repository\SqlProgramDefinitionRepository($this->sql),
        );
        $publication = $reader->version($program, new EntityId($cohort['year_id']), $catalog, $budget);
        if (
            $publication === null || (string) $release['published'] !== '1' ||
            $publication['catalog_revision'] !== $cohort['revision'] ||
            $publication['academic_year_code'] !== $cohort['year_code'] ||
            $publication['definition']['code'] !== $cohort['program_code'] ||
            $publication['definition']['title'] !== $cohort['program_title'] ||
            $release['program_code'] !== $cohort['program_code'] || $release['program_title'] !== $cohort['program_title'] ||
            (isset($receipts[$catalog->value]) && $receipts[$catalog->value] !== ['stream' => $anchor['id'], 'count' => 1])
        ) {
            throw new CorruptHistoryException();
        }
        $anchors[] = [$stream, $anchor];
        $receipts[$catalog->value] = ['stream' => $anchor['id'], 'count' => 1];
        return $publication['stream_version'];
    }

    private function catalog(array $cohort, string $program): array
    {
        $release = $this->evidence->row('sis_program_catalogs', $cohort['catalog_id'])
        ?? throw new CorruptHistoryException();
        $year = $this->evidence->row('sis_academic_years', $cohort['year_id']) ?? throw new CorruptHistoryException();
        if (
            $release['program_id'] !== $program || $release['year_id'] !== $cohort['year_id'] ||
            (string) $release['revision'] !== (string) $cohort['revision'] || $year['code'] !== $cohort['year_code']
        ) {
            throw new CorruptHistoryException();
        }
        return [$release, $year];
    }

    private function verifyGraduation(
        array $facts,
        string $status,
        array $closures,
        HistoryReadBudget $budget,
        array &$anchors,
        array &$receipts,
    ): void {
        $stream = \Domain\Graduation\Service\GraduationReader::stream(new EntityId($facts['assignment_id']));
        $anchor = $this->anchor($stream);
        if ($anchor === null) {
            if (
                $this->evidence->row('sis_graduation_cases', $facts['assignment_id']) !== null ||
                $this->evidence->row('sis_graduation_report_index', $facts['assignment_id']) !== null
            ) {
                throw new CorruptHistoryException();
            }
            return;
        }

        $root = \Domain\Graduation\GraduationCase::root($stream->aggregateId);
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $root->accept($stored);
                $payload = $stored->event->payload();
                $operation = $stored->operation;
                if ($operation === null || $operation->value !== $payload['decision_id']) {
                    throw new CorruptHistoryException();
                }
                if ($payload['action'] === 'confer') {
                    $closureId = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion($operation, 'graduation.close');
                    $closure = $closures[$closureId->value] ?? throw new CorruptHistoryException();
                    if (
                        $status !== 'closed' || $closure->context->correlation?->value !== $operation->value ||
                        $closure->context->actor?->value !== $stored->context->actor?->value
                    ) {
                        throw new CorruptHistoryException();
                    }
                }
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $state = $root->state();
        if (
            $root->playhead() !== (int) $anchor['version'] || $state['student_id'] !== $facts['student_id'] ||
            $state['person_id'] !== $facts['person_id']
        ) {
            throw new CorruptHistoryException();
        }
        $anchors[] = [$stream, $anchor];
    }

    private function assertActiveClaims(array $assignments, array $repairs): void
    {
        $planned = array_column(array_column($repairs, 'wanted'), null, 'id');
        foreach ($assignments as $assignment) {
            $active = $this->sql->rows('sis_student_programs', [
                'student_id' => $assignment['student_id'],
                'program_id' => $assignment['program_id'],
                'status' => 'active',
            ], count($planned) + 2);
            $claims = $planned + array_column($active, null, 'id');
            foreach ($claims as $id => $claim) {
                if (
                    $id !== $assignment['id'] && $claim['program_id'] === $assignment['program_id'] &&
                    $claim['status'] === 'active'
                ) {
                    throw new CorruptHistoryException();
                }
            }
        }
    }

    private function assertClaims(array $facts): void
    {
        $claims = $this->sql->rows('sis_students', ['person_id' => $facts['person_id']], 2);
        if ($claims !== [] && array_column($claims, 'id') !== [$facts['student_id']]) {
            throw new CorruptHistoryException();
        }
        $claims = $this->sql->rows('sis_student_programs', array_intersect_key($facts, array_flip([
            'student_id', 'program_id', 'entry_term_id',
        ])), 2);
        if ($claims !== [] && array_column($claims, 'id') !== [$facts['assignment_id']]) {
            throw new CorruptHistoryException();
        }
    }

    private function references(array $facts): array
    {
        return [
            $this->evidence->row('sis_persons', $facts['person_id']) ?? throw new CorruptHistoryException(),
            $this->evidence->row('sis_programs', $facts['program_id']) ?? throw new CorruptHistoryException(),
            $this->evidence->row('sis_terms', $facts['entry_term_id']) ?? throw new CorruptHistoryException(),
        ];
    }

    private function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 2);
        return $rows === [] ? null : $this->evidence->anchor($stream);
    }
}
