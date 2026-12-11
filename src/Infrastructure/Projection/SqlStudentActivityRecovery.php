<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\StudentActivity;
use Domain\Student\ValueObject\StudentActivityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlStudentActivityRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private StudentRecordRepository $students,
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
            $route = $this->evidence->row('sis_students', $student->value);
            if ($route === null) {
                return 'not_found';
            }
            $person = new EntityId($route['person_id']);
            if ($apply) {
                $this->students->lock($student);
                $this->sql->lock('sis_persons', $person->value, 'id');
            }
            if ($this->evidence->row('sis_students', $student->value) !== $route) {
                throw new ConcurrentModificationException('The student activity route changed.');
            }
            $identity = $this->evidence->row('sis_persons', $person->value) ?? throw new CorruptHistoryException();
            $before = $this->evidence->row('sis_student_activity', $student->value);
            $stream = new StreamReference(new StudentActivityId($student->value), 'student_activity');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $student->value,
            ], 2);
            if ($heads === [] && $before === null) {
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $root = StudentActivity::root($stream->aggregateId);
            $receipts = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException('The activity history changed.');
                }
                foreach ($page->events as $event) {
                    $root->acceptHistorical($event->event);
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);

            if (
                $root->playhead() !== (int) $anchor['version'] || $root->person() !== $person->value ||
                $root->active() === null
            ) {
                throw new CorruptHistoryException();
            }
            $receiptStamp = $this->evidence->verifyReceipts($receipts, $budget);
            $wanted = ['id' => $student->value] + $root->marker();
            $markerChanged = !$this->sameMarker($before, $wanted);
            $active = (int) $root->active();
            $flagChanged = (string) $route['active'] !== (string) $active;
            if (
                $this->evidence->row('sis_student_activity', $student->value) !== $before ||
                $this->evidence->row('sis_students', $student->value) !== $route ||
                $this->evidence->anchor($stream) !== $anchor
            ) {
                throw new ConcurrentModificationException('The student activity source changed.');
            }
            if ($apply && $markerChanged) {
                if ($before === null) {
                    $this->sql->insert('sis_student_activity', $wanted);
                } elseif ($this->sql->update('sis_student_activity', $wanted, ['id' => $student->value]) !== 1) {
                    throw new ConcurrentModificationException('The activity marker changed.');
                }
            }
            if ($apply && $flagChanged) {
                $updated = $this->sql->update('sis_students', ['active' => $active], [
                    'id' => $student->value, 'person_id' => $person->value, 'active' => $route['active'],
                ]);
                if ($updated !== 1) {
                    throw new ConcurrentModificationException('The current activity flag changed.');
                }
            }
            $after = $this->evidence->row('sis_students', $student->value);
            $marker = $this->evidence->row('sis_student_activity', $student->value);
            $projectionMatches = $apply
                ? ($after !== null && (string) $after['active'] === (string) $active
                    && $this->sameMarker($marker, $wanted))
                : ($after === $route && $marker === $before);
            if (
                !$projectionMatches || $after === null ||
                array_diff_key($after, ['active' => true]) !== array_diff_key($route, ['active' => true]) ||
                $this->evidence->row('sis_persons', $person->value) !== $identity ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $receiptStamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException('The activity recovery boundary changed.');
            }
            $budget->checkTime();
            return match (true) {
                !$markerChanged && !$flagChanged => 'ready',
                $apply => 'applied',
                default => 'needs_reconciliation',
            };
        });
    }

    private function sameMarker(?array $actual, array $wanted): bool
    {
        if ($actual === null || !isset($actual['stream_version'])) {
            return false;
        }
        $actual['stream_version'] = (string) $actual['stream_version'];
        $wanted['stream_version'] = (string) $wanted['stream_version'];
        ksort($actual);
        ksort($wanted);
        return $actual === $wanted;
    }
}
