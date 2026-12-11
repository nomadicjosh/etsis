<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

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
use Domain\Student\Repository\StudentStandingRepository;
use Domain\Student\Service\StudentStandingLedger;
use Domain\Student\ValueObject\StudentStandingId;
use Infrastructure\EventSourcing\SqlStreamPositionBoundary;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlStandingReconciliation
{
    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private StudentRecordRepository $students,
        private StudentStandingRepository $standing,
        private StudentStandingLedger $ledger,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(EntityId $pursuit, bool $apply, int $limit): string
    {
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        $maintenance = $apply ? $this->maintenance->status() : null;
        if ($apply && $maintenance?->status !== 'down') {
            return 'maintenance_required';
        }

        return $this->transactions->run(function () use ($pursuit, $apply, $budget, $maintenance): string {
            $assignment = $this->students->assignment($pursuit);
            $student = $assignment->studentId;
            if ($apply) {
                $this->students->lock($student);
            }
            $stream = new StreamReference(new StudentStandingId($pursuit->value), 'student_standing');
            $key = ['stream_type' => $stream->type, 'aggregate_id' => $pursuit->value];
            $anchors = $this->sql->rows('sis_history_streams', $key, 2);
            if (count($anchors) > 1) {
                throw new CorruptHistoryException();
            }
            $head = $this->history->latest($stream);
            if ($head === null) {
                return 'not_tracked';
            }
            $anchor = $anchors[0] ?? throw new CorruptHistoryException();
            $streamId = new EntityId($anchor['id']);
            $before = $this->projection($student, $pursuit);
            $evidence = new SqlProjectionRecoveryEvidence($this->sql, $this->history);
            $receipts = [];
            $root = $this->ledger->replay(
                $student,
                $pursuit,
                $budget,
                observe: static function (StoredEvent $stored) use (&$receipts, $anchor): void {
                    if ($stored->operation?->value !== $stored->event->payload()['operation_id']) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                },
            );
            $stamp = $evidence->verifyReceipts($receipts, $budget);
            $rows = $root->rows();
            if (
                $root->playhead() !== $head->event->playhead() ||
                (string) $root->playhead() !== (string) $anchor['version'] ||
                $anchor['head_hash'] !== $head->hash
            ) {
                throw new ConcurrentModificationException('The standing history changed.');
            }
            SqlStreamPositionBoundary::assertCommitted($this->sql, $streamId);
            try {
                $matches = $rows === $this->standing->rows($student, $pursuit);
            } catch (CorruptHistoryException) {
                $matches = false;
            }
            if ($before !== $this->projection($student, $pursuit)) {
                throw new ConcurrentModificationException('The standing view changed.');
            }
            if ($apply && !$matches) {
                $this->standing->project($student, $pursuit, $rows);
                if ($this->standing->rows($student, $pursuit) !== $rows) {
                    throw new ConcurrentModificationException('The standing view changed.');
                }
            }
            SqlStreamPositionBoundary::assertCommitted($this->sql, $streamId);
            if (
                $evidence->receiptStamp($receipts, $budget) !== $stamp ||
                $this->history->latest($stream)?->hash !== $head->hash ||
                $this->sql->rows('sis_history_streams', $key, 2) !== $anchors ||
                $this->students->assignment($pursuit) != $assignment ||
                ((!$apply || $matches) && $before !== $this->projection($student, $pursuit)) ||
                ($maintenance !== null && $this->maintenance->status()->revision() !== $maintenance->revision())
            ) {
                throw new ConcurrentModificationException('The standing recovery boundary changed.');
            }
            $budget->checkTime();
            return $matches ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    /** @return array<string, array<string, mixed>> */
    private function projection(EntityId $student, EntityId $pursuit): array
    {
        $rows = $this->sql->rows('sis_student_standing', ['pursuit_id' => $pursuit->value], 51);
        if (count($rows) > 50) {
            throw new CorruptHistoryException();
        }
        $unique = [];
        foreach ($rows as $row) {
            if ($row['student_id'] !== $student->value || isset($unique[$row['id']])) {
                throw new CorruptHistoryException();
            }
            $unique[$row['id']] = $row;
        }
        ksort($unique);
        return $unique;
    }
}
