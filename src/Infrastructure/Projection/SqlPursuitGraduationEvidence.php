<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPursuitGraduationEvidence
{
    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private SqlProjectionRecoveryEvidence $evidence,
    ) {
    }

    public function verify(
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

    public function anchor(StreamReference $stream): ?array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 2);
        return $rows === [] ? null : $this->evidence->anchor($stream);
    }
}
