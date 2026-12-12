<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Event\StudentProgramWasAssigned;
use Domain\Student\ValueObject\StudentProgramStatusId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlOriginalPursuitMatriculationRoute
{
    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private SqlProjectionRecoveryEvidence $evidence,
    ) {
    }

    public function application(EntityId $pursuit, HistoryReadBudget $budget): ?EntityId
    {
        $stream = new StreamReference(new StudentProgramStatusId($pursuit->value), 'student_program_status');
        $heads = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => $pursuit->value,
        ], 1);
        if ($heads === []) {
            return null;
        }
        $anchor = $this->evidence->anchor($stream);
        $page = $budget->page($this->history, $stream, limit: 1);
        $opening = $page->events[0] ?? throw new CorruptHistoryException();
        $correlation = $opening->context->correlation;
        if (
            $page->throughVersion !== (int) $anchor['version'] ||
            !$opening->event instanceof StudentProgramWasAssigned || $opening->context->origin !== 'command' ||
            $opening->event->playhead() !== 1 || $opening->operation?->value !== $pursuit->value ||
            $correlation === null || $correlation->value === $pursuit->value
        ) {
            throw new CorruptHistoryException();
        }
        $this->evidence->verifyReceipts([$pursuit->value => ['stream' => $anchor['id'], 'count' => 1]], $budget);
        $receipt = $this->evidence->row('sis_history_operations', $correlation->value);
        $head = $receipt === null ? null : $this->evidence->row('sis_history_streams', $receipt['stream_id']);
        if ($head === null || $head['stream_type'] !== 'matriculation') {
            throw new CorruptHistoryException();
        }

        return new EntityId($head['aggregate_id']);
    }
}
