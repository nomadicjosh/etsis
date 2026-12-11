<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Graduation\Repository\GraduationReportReconciliation;
use Domain\Graduation\Repository\GraduationRepository;
use Domain\Graduation\Service\GraduationReader;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\EventSourcing\SqlStreamPositionBoundary;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

/** Bounded operator replay; promotes only disposable reporting, never business decisions or a journal. */
final readonly class SqlGraduationReportReconciliation implements GraduationReportReconciliation
{
    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private GraduationRepository $records,
        private GraduationReader $reader,
        private StudentRecordRepository $students,
        private SqlGraduationReportProjection $projection,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(?EntityId $pursuit, ?EntityId $after, bool $apply, int $eventLimit = 500): array
    {
        if (($pursuit !== null && $after !== null) || $eventLimit < 1 || $eventLimit > 2000) {
            throw new InvalidArgumentException();
        }
        $next = null;
        if ($pursuit === null) {
            $q = $this->sql->quote(...);
            $heads = $this->sql->fetch(
                'SELECT ' . $q('aggregate_id') . ' FROM ' . $q('sis_history_streams')
                . ' WHERE ' . $q('stream_type') . ' = ?'
                . ($after === null ? '' : ' AND ' . $q('aggregate_id') . ' > ?')
                . ' ORDER BY ' . $q('aggregate_id'),
                $after === null ? ['graduation'] : ['graduation', $after->value],
                2
            );
            if ($heads === []) {
                return ['status' => 'empty', 'pursuit_reference' => null, 'next_after' => null];
            }
            $pursuit = new EntityId($heads[0]['aggregate_id']);
            $next = count($heads) > 1 ? $pursuit->value : null;
        }
        return $this->transactions->run(function () use ($pursuit, $apply, $eventLimit, $next): array {
            $stream = GraduationReader::stream($pursuit);
            $budget = new HistoryReadBudget(
                maximumEvents: $eventLimit,
                maximumBytes: 4_194_304,
                maximumMilliseconds: 5000
            );
            $headKey = ['stream_type' => $stream->type, 'aggregate_id' => $pursuit->value];
            $streamRows = $this->sql->rows('sis_history_streams', $headKey, 2);
            if (count($streamRows) > 1) {
                throw new CorruptHistoryException();
            }
            $streamRow = $streamRows[0] ?? null;
            $head = $this->history->latest($stream);
            if ($head === null) {
                return ['status' => 'not_tracked', 'pursuit_reference' => $pursuit->value, 'next_after' => $next];
            }
            $assignment = $this->students->assignment($pursuit);
            if ($apply) {
                $this->students->lock($assignment->studentId);
            }
            $case = $this->records->find($pursuit);
            $previous = $this->projection->current($pursuit);
            $root = $this->reader->load($assignment->studentId, $pursuit, $budget);
            if (
                $streamRow === null || (int) $streamRow['version'] !== $root->playhead() ||
                $root->playhead() !== $head->event->playhead()
            ) {
                throw new ConcurrentModificationException('The graduation reporting source changed.');
            }
            $streamId = new EntityId($streamRow['id']);
            SqlStreamPositionBoundary::assertCommitted($this->sql, $streamId);
            $plain = SqlGraduationReportProjection::fromRoot($root, $head->hash);
            $matches = false;
            if ($previous !== null) {
                try {
                    $matches = ProtectedEventCodec::canonical($this->projection->verified($previous))
                        === ProtectedEventCodec::canonical($plain);
                } catch (CorruptHistoryException) {
                    // Explicit apply may repair only this read model after complete verified replay.
                }
            }
            if ($apply && !$matches) {
                $this->projection->replace($plain, $previous);
            } elseif ($this->projection->current($pursuit) !== $previous) {
                throw new ConcurrentModificationException('The graduation reporting projection changed.');
            }
            SqlStreamPositionBoundary::assertCommitted($this->sql, $streamId);
            if ($this->sql->rows('sis_history_streams', $headKey, 2) !== $streamRows) {
                throw new ConcurrentModificationException('The graduation reporting source changed.');
            }
            $end = $this->history->latest($stream);
            if (
                $end === null || $end->hash !== $head->hash || $end->event->playhead() !== $root->playhead()
                || $this->records->find($pursuit) !== $case
                || $this->students->assignment($pursuit) != $assignment
            ) {
                throw new ConcurrentModificationException('The graduation reporting source changed.');
            }
            if (
                $apply && ProtectedEventCodec::canonical($this->projection->verified(
                    $this->projection->current($pursuit),
                )) !== ProtectedEventCodec::canonical($plain)
            ) {
                throw new CorruptHistoryException();
            }
            $budget->checkTime();
            return ['status' => $matches ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation'),
                'pursuit_reference' => $pursuit->value, 'position' => $root->playhead(), 'next_after' => $next];
        });
    }
}
