<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Catalog\Repository\CatalogYearRepository;
use Domain\Catalog\Service\PublishedProgramReader;
use Domain\Catalog\ValueObject\ProgramPublicationId;
use Domain\Communications\Service\MessageCipher;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Student\Event\StudentCohortWasChanged;
use Domain\Student\Event\StudentProgramWasAssigned;
use Domain\Student\Event\StudentProgramWasReplaced;
use Domain\Student\Event\StudentProgramStatusWasChanged;
use Domain\Student\Event\StudentProgramWasObserved;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentProgramStatusLedger;
use Domain\Student\StudentProgramStatus;
use Domain\Student\ValueObject\StudentProgramStatusId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPursuitRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private StudentRecordRepository $students,
        private CatalogYearRepository $catalogs,
        private PublishedProgramReader $publications,
        private StudentProgramStatusLedger $statuses,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
        private MessageCipher $cipher,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $pursuit, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($pursuit, $apply, $window, $budget): string {
            $route = $this->evidence->row('sis_student_programs', $pursuit->value);
            $before = $this->evidence->row('sis_program_status_streams', $pursuit->value);
            $binding = $this->binding($pursuit);
            $stream = new StreamReference(new StudentProgramStatusId($pursuit->value), 'student_program_status');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $pursuit->value,
            ], 2);
            if ($heads === [] && $before === null) {
                return $route === null ? 'not_found' : 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $root = StudentProgramStatus::root($stream->aggregateId);
            $cursor = null;
            $receipts = $changes = $closures = [];
            $observation = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException('The pursuit history changed.');
                }
                foreach ($page->events as $event) {
                    if (
                        $route === null && (
                            $event->event instanceof StudentProgramWasReplaced ||
                            ($event->event->playhead() === 1 && (
                                !$event->event instanceof StudentProgramWasAssigned ||
                                $event->context->origin !== 'command' ||
                                $event->operation?->value !== $pursuit->value ||
                                $event->context->correlation?->value !== $pursuit->value
                            ))
                        )
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $root->acceptHistorical($event->event);
                    if ($event->event instanceof StudentProgramWasObserved) {
                        $observation = $event;
                    }
                    if ($event->event instanceof StudentCohortWasChanged) {
                        $reviewedPosition = $event->event->playhead() - 1;
                        if (
                            $reviewedPosition === 1 && $observation !== null && $event->operation !== null &&
                            $observation->operation?->value === PublishedGradeId::forVersion(
                                $event->operation,
                                'cohort.observation',
                            )->value
                        ) {
                            if ($observation->context->correlation?->value !== $event->operation->value) {
                                throw new CorruptHistoryException();
                            }
                            $reviewedPosition = 0;
                        }
                        $changes[] = [$event, $reviewedPosition];
                    }
                    if (
                        $event->event instanceof StudentProgramStatusWasChanged &&
                        $event->event->payload()['status'] === 'closed'
                    ) {
                        $closures[$event->event->payload()['decision_id']] = $event;
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);

            $facts = $root->facts() ?? throw new CorruptHistoryException();
            $student = new EntityId($facts['student_id']);
            if ($apply) {
                $this->students->lock($student);
            }
            if ($this->evidence->row('sis_student_programs', $pursuit->value) !== $route) {
                throw new ConcurrentModificationException('The pursuit route changed.');
            }
            $identity = $this->evidence->row('sis_students', $student->value) ?? throw new CorruptHistoryException();
            if (
                $route === null && (
                    $this->evidence->row('sis_programs', $facts['program_id']) === null ||
                    $this->sql->rows('sis_history_streams', [
                        'stream_type' => 'graduation', 'aggregate_id' => $pursuit->value,
                    ], 1) !== []
                )
            ) {
                throw new CorruptHistoryException();
            }
            if (
                $root->playhead() !== (int) $anchor['version'] ||
                ($before !== null && $before['student_id'] !== $student->value)
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['id', 'student_id', 'program_id'] as $field) {
                if ($route !== null && $route[$field] !== $facts[$field]) {
                    throw new CorruptHistoryException();
                }
            }
            $entryTermChanged = ($route['entry_term_id'] ?? null) !== $facts['entry_term_id'];
            if (
                $entryTermChanged && (
                    $this->evidence->row('sis_terms', $facts['entry_term_id']) === null ||
                    $this->sql->rows('sis_student_programs', array_intersect_key($facts, [
                        'student_id' => true, 'program_id' => true, 'entry_term_id' => true,
                    ]), 1) !== []
                )
            ) {
                throw new CorruptHistoryException();
            }
            $target = array_intersect_key($facts, ['entry_term_id' => true, 'status' => true]);
            $statusChanged = ($route['status'] ?? null) !== $facts['status'];
            if ($statusChanged && $facts['status'] === 'active') {
                $this->assertMayRestoreActive($facts);
            }
            $wanted = ['id' => $pursuit->value, 'student_id' => $student->value,
                'stream_version' => $root->playhead(), 'last_decision_id' => $root->decision()];
            $markerChanged = !$this->matches($before, $wanted);

            $graduation = new SqlPursuitGraduationEvidence($this->sql, $this->history, $this->evidence);
            $graduationAnchors = [];
            $graduation->verify(
                ['assignment_id' => $pursuit->value, 'person_id' => $identity['person_id']] + $facts,
                $facts['status'],
                $closures,
                $budget,
                $graduationAnchors,
                $receipts,
            );
            $catalog = $root->cohort() ?? ($root->assignmentSource()['cohort'] ?? null);
            $version = $root->cohortVersion();
            $targetBinding = null;
            $publicationChecks = [];
            $program = new EntityId($facts['program_id']);
            $publicationStream = new StreamReference(new ProgramPublicationId($program->value), 'program_publication');
            $publicationAnchor = null;
            $legacyCohortChanges = $catalog !== null && $version === null && (
                (int) ($binding['version'] ?? 0) > 0 ||
                $this->sql->rows('sis_student_catalog_changes', ['assignment_id' => $pursuit->value], 1) !== []
            );
            if ($legacyCohortChanges && ($graduationAnchors === [] || $binding === null)) {
                throw new CorruptHistoryException();
            }
            if ($catalog !== null && !$legacyCohortChanges) {
                $catalogId = new EntityId($catalog['catalog_id']);
                $publicationAnchor = $this->evidence->anchor($publicationStream);
                $release = $this->catalogs->release($catalogId);
                $position = $this->verifyPublication($program, $catalog, $release, $budget);
                $publicationChecks[$catalogId->value] = [$catalog, $release, $position];
                if (isset($receipts[$catalogId->value])) {
                    throw new CorruptHistoryException();
                }
                $receipts[$catalogId->value] = ['stream' => $publicationAnchor['id'], 'count' => 1];
                $targetBinding = ['assignment_id' => $pursuit->value,
                    'catalog_id' => $catalogId->value, 'version' => $version ?? 0];
            }
            $actionPlans = [];
            $actions = new SqlCohortChangeReceiptRecovery($this->evidence, $this->cipher);
            $actionChanged = false;
            foreach ($changes as [$change, $reviewedPosition]) {
                $selected = $change->event->payload()['catalog'];
                $catalogId = $selected['catalog_id'];
                if ($publicationAnchor === null) {
                    throw new CorruptHistoryException();
                }
                if (!isset($publicationChecks[$catalogId])) {
                    $release = $this->catalogs->release(new EntityId($catalogId));
                    $position = $this->verifyPublication($program, $selected, $release, $budget);
                    $publicationChecks[$catalogId] = [$selected, $release, $position];
                }
                [$verified, , $position] = $publicationChecks[$catalogId];
                $receipt = ['stream' => $publicationAnchor['id'], 'count' => 1];
                if ($verified !== $selected || (isset($receipts[$catalogId]) && $receipts[$catalogId] !== $receipt)) {
                    throw new CorruptHistoryException();
                }
                $receipts[$catalogId] = $receipt;
                $plan = $actions->plan($facts, $change, $reviewedPosition, $position, $apply);
                $actionPlans[] = $plan;
                $actionChanged = $actionChanged || $plan[1] !== null;
            }
            $receiptStamp = $this->evidence->verifyReceipts($receipts, $budget);
            $bindingChanged = $targetBinding !== null && !$this->matches($binding, $targetBinding);
            $changed = $entryTermChanged || $statusChanged || $markerChanged || $bindingChanged || $actionChanged;
            if (
                $this->binding($pursuit) !== $binding ||
                $this->evidence->row('sis_program_status_streams', $pursuit->value) !== $before ||
                $this->evidence->row('sis_student_programs', $pursuit->value) !== $route ||
                $this->evidence->anchor($stream) !== $anchor
            ) {
                throw new ConcurrentModificationException('The pursuit recovery source changed.');
            }
            if ($apply && $changed) {
                $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
                if ($route === null) {
                    $repair->apply(['sis_student_programs' => ['before' => null, 'wanted' => $facts]]);
                }
                if ($markerChanged) {
                    if ($before === null) {
                        $this->sql->insert('sis_program_status_streams', $wanted);
                    } else {
                        $updated = $this->sql->update('sis_program_status_streams', $wanted, ['id' => $pursuit->value]);
                        if ($updated !== 1) {
                            throw new ConcurrentModificationException('The pursuit marker changed.');
                        }
                    }
                }
                if ($bindingChanged) {
                    if ($binding === null) {
                        $this->sql->insert(
                            'sis_student_catalogs',
                            ['id' => EntityId::generate()->value] + $targetBinding,
                        );
                    } else {
                        $updated = $this->sql->update('sis_student_catalogs', $targetBinding, ['id' => $binding['id']]);
                        if ($updated !== 1) {
                            throw new ConcurrentModificationException('The cohort binding changed.');
                        }
                    }
                }
                foreach ($actionPlans as [$prior, $action]) {
                    if ($action !== null) {
                        $repair->apply(['sis_student_catalog_changes' => ['before' => $prior, 'wanted' => $action]]);
                    }
                }
                if ($route !== null && ($entryTermChanged || $statusChanged)) {
                    $repair->apply(['sis_student_programs' => ['before' => $route, 'wanted' => $target + $route]]);
                }
            }

            if ($apply || !$changed) {
                $this->statuses->verify($this->students->assignment($pursuit), $budget);
            }
            if ($statusChanged && $facts['status'] === 'active') {
                $this->assertMayRestoreActive($facts);
            }
            $after = $this->evidence->row('sis_student_programs', $pursuit->value);
            $currentBinding = $this->binding($pursuit);
            $marker = $this->evidence->row('sis_program_status_streams', $pursuit->value);
            $bindingStable = $apply && $bindingChanged
                ? $this->matches($currentBinding, $targetBinding)
                : $currentBinding === $binding;
            $expectedRoute = $route === null ? $facts : array_replace($route, $target);
            if (
                ($apply ? !$this->matches($after, $expectedRoute) : $after !== $route) ||
                ($apply ? !$this->matches($marker, $wanted) : $marker !== $before) ||
                !$bindingStable ||
                $this->evidence->row('sis_students', $student->value) !== $identity ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $receiptStamp
            ) {
                throw new ConcurrentModificationException('The pursuit recovery boundary changed.');
            }
            foreach ($actionPlans as [$prior, $action]) {
                $expected = $apply && $action !== null ? $action : $prior;
                if ($this->evidence->row('sis_student_catalog_changes', ($action ?? $prior)['id']) != $expected) {
                    throw new ConcurrentModificationException('A cohort action receipt changed.');
                }
            }
            if ($publicationAnchor !== null && $publicationAnchor !== $this->evidence->anchor($publicationStream)) {
                throw new ConcurrentModificationException('The catalog publication history changed.');
            }
            foreach ($publicationChecks as $catalogId => [, $release]) {
                if ($release !== $this->catalogs->release(new EntityId($catalogId))) {
                    throw new ConcurrentModificationException('The retained catalog changed.');
                }
            }
            foreach ($graduationAnchors as [$graduationStream, $graduationAnchor]) {
                if ($graduation->anchor($graduationStream) !== $graduationAnchor) {
                    throw new ConcurrentModificationException('The graduation history changed.');
                }
            }
            if ($window !== null && $window->revision() !== $this->maintenance->status()->revision()) {
                throw new ConcurrentModificationException('The pursuit maintenance window changed.');
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function binding(EntityId $pursuit): ?array
    {
        $rows = $this->sql->rows('sis_student_catalogs', ['assignment_id' => $pursuit->value], 2);
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows[0] ?? null;
    }

    private function assertMayRestoreActive(array $route): void
    {
        $active = $this->sql->rows('sis_student_programs', [
            'student_id' => $route['student_id'], 'program_id' => $route['program_id'], 'status' => 'active',
        ], 2);
        if (count($active) > 1 || ($active !== [] && $active[0]['id'] !== $route['id'])) {
            throw new CorruptHistoryException();
        }
        $graduation = $this->sql->rows('sis_history_streams', [
            'stream_type' => 'graduation', 'aggregate_id' => $route['id'],
        ], 1);
        if ($graduation !== []) {
            throw new CorruptHistoryException();
        }
    }

    private function verifyPublication(
        EntityId $program,
        array $catalog,
        array $release,
        HistoryReadBudget $budget,
    ): int {
        $snapshot = StudentProgramStatusLedger::catalogSnapshot($release);
        $publication = $this->publications->version(
            $program,
            new EntityId($catalog['year_id']),
            new EntityId($catalog['catalog_id']),
            $budget,
        );
        if (
            !$release['published'] || $snapshot['program_id'] !== $program->value ||
            !$this->matches($snapshot, $catalog) || $publication === null ||
            $publication['catalog_revision'] !== $snapshot['revision'] ||
            $publication['academic_year_code'] !== $snapshot['year_code'] ||
            $publication['definition']['code'] !== $snapshot['program_code'] ||
            $publication['definition']['title'] !== $snapshot['program_title']
        ) {
            throw new CorruptHistoryException();
        }
        return $publication['stream_version'];
    }

    private function matches(?array $actual, array $expected): bool
    {
        if ($actual === null) {
            return false;
        }
        foreach ($expected as $field => $value) {
            if (!array_key_exists($field, $actual)) {
                return false;
            }
            if (is_int($value) ? (string) $actual[$field] !== (string) $value : $actual[$field] !== $value) {
                return false;
            }
        }
        return true;
    }
}
