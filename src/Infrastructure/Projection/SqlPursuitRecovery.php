<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Catalog\Repository\CatalogYearRepository;
use Domain\Catalog\Service\PublishedProgramReader;
use Domain\Catalog\ValueObject\ProgramPublicationId;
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
            if ($route === null) {
                return 'not_found';
            }
            $student = new EntityId($route['student_id']);
            if ($apply) {
                $this->students->lock($student);
            }
            if ($this->evidence->row('sis_student_programs', $pursuit->value) !== $route) {
                throw new ConcurrentModificationException('The pursuit route changed.');
            }
            $identity = $this->evidence->row('sis_students', $student->value) ?? throw new CorruptHistoryException();
            $before = $this->evidence->row('sis_program_status_streams', $pursuit->value);
            $binding = $this->binding($pursuit);
            $stream = new StreamReference(new StudentProgramStatusId($pursuit->value), 'student_program_status');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $pursuit->value,
            ], 2);
            if ($heads === [] && $before === null) {
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $root = StudentProgramStatus::root($stream->aggregateId);
            $cursor = null;
            $receipts = [];
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException('The pursuit history changed.');
                }
                foreach ($page->events as $event) {
                    $root->acceptHistorical($event->event);
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);

            $facts = $root->facts() ?? throw new CorruptHistoryException();
            if (
                $root->playhead() !== (int) $anchor['version'] ||
                ($before !== null && $before['student_id'] !== $student->value)
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['id', 'student_id', 'program_id', 'entry_term_id'] as $field) {
                if ($route[$field] !== $facts[$field]) {
                    throw new CorruptHistoryException();
                }
            }
            $statusChanged = $route['status'] !== $facts['status'];
            if ($statusChanged && $facts['status'] === 'active') {
                $this->assertMayRestoreActive($route);
            }
            $wanted = ['id' => $pursuit->value, 'student_id' => $student->value,
                'stream_version' => $root->playhead(), 'last_decision_id' => $root->decision()];
            $markerChanged = !$this->matches($before, $wanted);

            $catalog = $root->cohort() ?? ($root->assignmentSource()['cohort'] ?? null);
            $version = $root->cohortVersion();
            $release = $publicationStream = $publicationAnchor = $targetBinding = null;
            if ($catalog !== null) {
                if ($version === null) {
                    $changes = $this->sql->rows('sis_student_catalog_changes', ['assignment_id' => $pursuit->value], 1);
                    if ((int) ($binding['version'] ?? 0) > 0 || $changes !== []) {
                        throw new CorruptHistoryException();
                    }
                }
                $catalogId = new EntityId($catalog['catalog_id']);
                $program = new EntityId($facts['program_id']);
                $publicationStream = new StreamReference(
                    new ProgramPublicationId($program->value),
                    'program_publication',
                );
                $publicationAnchor = $this->evidence->anchor($publicationStream);
                $release = $this->catalogs->release($catalogId);
                $this->verifyPublication($program, $catalog, $release, $budget);
                if (isset($receipts[$catalogId->value])) {
                    throw new CorruptHistoryException();
                }
                $receipts[$catalogId->value] = ['stream' => $publicationAnchor['id'], 'count' => 1];
                $targetBinding = ['assignment_id' => $pursuit->value,
                    'catalog_id' => $catalogId->value, 'version' => $version ?? 0];
            }
            $receiptStamp = $this->evidence->verifyReceipts($receipts, $budget);
            $bindingChanged = $targetBinding !== null && !$this->matches($binding, $targetBinding);
            $changed = $statusChanged || $markerChanged || $bindingChanged;
            if (
                $this->binding($pursuit) !== $binding ||
                $this->evidence->row('sis_program_status_streams', $pursuit->value) !== $before ||
                $this->evidence->row('sis_student_programs', $pursuit->value) !== $route ||
                $this->evidence->anchor($stream) !== $anchor
            ) {
                throw new ConcurrentModificationException('The pursuit recovery source changed.');
            }
            if ($apply && $changed) {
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
                if ($statusChanged) {
                    $updated = $this->sql->update(
                        'sis_student_programs',
                        ['status' => $facts['status']],
                        ['id' => $pursuit->value, 'status' => $route['status']],
                    );
                    if ($updated !== 1) {
                        throw new ConcurrentModificationException('The pursuit status changed.');
                    }
                }
            }

            if ($apply || !$changed) {
                $this->statuses->verify($this->students->assignment($pursuit), $budget);
            }
            if ($statusChanged && $facts['status'] === 'active') {
                $this->assertMayRestoreActive($route);
            }
            $after = $this->evidence->row('sis_student_programs', $pursuit->value);
            $currentBinding = $this->binding($pursuit);
            $marker = $this->evidence->row('sis_program_status_streams', $pursuit->value);
            $bindingStable = $apply && $bindingChanged
                ? $this->matches($currentBinding, $targetBinding)
                : $currentBinding === $binding;
            if (
                $after !== ($apply ? array_replace($route, ['status' => $facts['status']]) : $route) ||
                ($apply ? !$this->matches($marker, $wanted) : $marker !== $before) ||
                !$bindingStable ||
                $this->evidence->row('sis_students', $student->value) !== $identity ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $receiptStamp
            ) {
                throw new ConcurrentModificationException('The pursuit recovery boundary changed.');
            }
            if (
                $publicationStream !== null && (
                    $publicationAnchor !== $this->evidence->anchor($publicationStream) ||
                    $this->catalogs->release(new EntityId($catalog['catalog_id'])) !== $release
                )
            ) {
                throw new ConcurrentModificationException('The retained catalog changed.');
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
    ): void {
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
