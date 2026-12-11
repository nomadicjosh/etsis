<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentPrimaryProgramLedger;
use Domain\Student\Service\StudentProgramStatusLedger;
use Domain\Student\StudentPrimaryProgram;
use Domain\Student\ValueObject\StudentPrimaryProgramId;
use Domain\Student\ValueObject\StudentProgramStatusId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPrimaryProgramRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private AdmissionsRepository $admissions,
        private StudentRecordRepository $students,
        private StudentPrimaryProgramLedger $primary,
        private StudentProgramStatusLedger $statuses,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $student, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($student, $apply, $window, $budget): string {
            if ($apply) {
                $this->students->lock($student);
            }
            $before = $this->evidence->row('sis_students', $student->value);
            if ($before === null) {
                return 'not_found';
            }
            $marker = $this->evidence->row('sis_primary_program_streams', $student->value);
            $stream = new StreamReference(new StudentPrimaryProgramId($student->value), 'student_primary_program');
            if ($marker === null && $this->history->latest($stream) === null) {
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $root = StudentPrimaryProgram::root($stream->aggregateId);
            $cursor = null;
            $receipts = [];
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException('The primary designation history changed.');
                }
                foreach ($page->events as $event) {
                    $root->acceptHistorical($event->event);
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);

            $selected = $root->selection() ?? throw new CorruptHistoryException();
            if (
                $root->playhead() !== (int) $anchor['version'] ||
                $root->person() !== $before['person_id'] || $root->entryTerm() !== $before['entry_term_id']
            ) {
                throw new CorruptHistoryException();
            }
            $pursuit = new EntityId($selected['assignment_id']);
            $route = $this->evidence->row('sis_student_programs', $pursuit->value)
                ?? throw new CorruptHistoryException();
            $target = $this->students->assignment($pursuit);
            if (
                $target->studentId->value !== $student->value ||
                $target->programId->value !== $selected['program_id'] ||
                $target->entryTermId->value !== $selected['entry_term_id']
            ) {
                throw new CorruptHistoryException();
            }
            $expected = [
                'id' => $student->value,
                'assignment_id' => $pursuit->value,
                'stream_version' => $root->playhead(),
                'last_decision_id' => $root->decision(),
            ];
            $markerChanged = !$this->matches($marker, $expected);
            $pointerChanged = $before['primary_program_id'] !== $selected['program_id'];
            $changed = $markerChanged || $pointerChanged;
            $pursuitStream = new StreamReference(new StudentProgramStatusId($pursuit->value), 'student_program_status');
            $targetAnchor = null;
            if ($changed) {
                if ($target->status !== 'active') {
                    return 'unsupported_target';
                }
                $targetAnchor = $this->evidence->anchor($pursuitStream);
                $position = $this->statuses->verify(
                    $target,
                    $budget,
                    static function (StoredEvent $event) use (&$receipts, $targetAnchor): void {
                        SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $targetAnchor['id']);
                    },
                );
                if ($position !== (int) $targetAnchor['version']) {
                    throw new CorruptHistoryException();
                }
                $this->assertUniqueActive($route);
            }
            $receiptStamp = $this->evidence->verifyReceipts($receipts, $budget);
            if (
                $this->evidence->row('sis_primary_program_streams', $student->value) !== $marker ||
                $this->evidence->row('sis_students', $student->value) !== $before ||
                $this->evidence->row('sis_student_programs', $pursuit->value) !== $route
            ) {
                throw new ConcurrentModificationException('The primary recovery source changed.');
            }
            if ($apply && $changed) {
                if ($markerChanged) {
                    if ($marker === null) {
                        $this->sql->insert('sis_primary_program_streams', $expected);
                    } else {
                        $updated = $this->sql->update(
                            'sis_primary_program_streams',
                            $expected,
                            ['id' => $student->value],
                        );
                        if ($updated !== 1) {
                            throw new ConcurrentModificationException('The primary designation marker changed.');
                        }
                    }
                }
                if ($pointerChanged) {
                    $updated = $this->sql->update('sis_students', ['primary_program_id' => $selected['program_id']], [
                        'id' => $student->value, 'primary_program_id' => $before['primary_program_id'],
                    ]);
                    if ($updated !== 1) {
                        throw new ConcurrentModificationException('The primary program changed.');
                    }
                }
            }
            if ($apply || !$changed) {
                $this->primary->verify($this->admissions->student($student), $budget);
            }
            $after = $this->evidence->row('sis_students', $student->value);
            $afterMarker = $this->evidence->row('sis_primary_program_streams', $student->value);
            $expectedStudent = $apply
                ? array_replace($before, ['primary_program_id' => $selected['program_id']])
                : $before;
            if (
                $after !== $expectedStudent ||
                ($apply ? !$this->matches($afterMarker, $expected) : $afterMarker !== $marker) ||
                $this->evidence->row('sis_student_programs', $pursuit->value) !== $route ||
                $this->evidence->anchor($stream) !== $anchor ||
                ($targetAnchor !== null && $this->evidence->anchor($pursuitStream) !== $targetAnchor) ||
                $this->evidence->receiptStamp($receipts, $budget) !== $receiptStamp
            ) {
                throw new ConcurrentModificationException('The primary recovery boundary changed.');
            }
            if ($changed) {
                $this->assertUniqueActive($route);
            }
            if ($window !== null && $window->revision() !== $this->maintenance->status()->revision()) {
                throw new ConcurrentModificationException('The primary recovery maintenance window changed.');
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function assertUniqueActive(array $route): void
    {
        $active = $this->sql->rows('sis_student_programs', [
            'student_id' => $route['student_id'], 'program_id' => $route['program_id'], 'status' => 'active',
        ], 2);
        if (count($active) !== 1 || $active[0]['id'] !== $route['id']) {
            throw new CorruptHistoryException();
        }
    }

    private function matches(?array $actual, array $expected): bool
    {
        if ($actual === null || !isset($actual['stream_version'])) {
            return false;
        }
        $actual['stream_version'] = (string) $actual['stream_version'];
        $expected['stream_version'] = (string) $expected['stream_version'];
        ksort($actual);
        ksort($expected);
        return $actual === $expected;
    }
}
