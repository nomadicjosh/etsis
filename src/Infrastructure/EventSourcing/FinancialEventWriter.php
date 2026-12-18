<?php

declare(strict_types=1);

namespace Infrastructure\EventSourcing;

use Codefy\Domain\EventSourcing\DomainEvent;
use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Codefy\Domain\Aggregate\AggregateId;
use Codefy\Domain\EventSourcing\EventStream;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use LogicException;

/** Repositories enclose these appends and their projections in the same database transaction. */
final readonly class FinancialEventWriter
{
    /** The protected store's maximum events in one atomic append. */
    private const int BATCH = 50;

    public function __construct(private HistoricalEventStore $history, private HistoricalSchemaRegistry $schemas)
    {
    }

    public function append(
        #[\SensitiveParameter] EventSourcedAggregate $aggregate,
        #[\SensitiveParameter] EventContext $context,
    ): void {
        if ($context->origin !== 'command' || $context->actor === null || $context->reason === null) {
            throw new InvalidArgumentException('An attributed financial command and protected reason are required.');
        }
        $stream = $this->schemas->streamFor($aggregate->aggregateId());
        if (!in_array($stream->type, ['student_account', 'billing_rule', 'journal'], true)) {
            throw new LogicException('A financial event stream is required.');
        }
        $events = [];
        foreach ($aggregate->getRecordedEvents() as $event) {
            if (!$event instanceof DomainEvent) {
                throw new LogicException('Invalid financial event.');
            }
            if (isset($event->payload()['actor_id']) && $event->payload()['actor_id'] !== $context->actor->value) {
                throw new InvalidArgumentException('The financial event and trusted actor must agree.');
            }
            $events[] = $event;
        }
        // One receipt per command and stream batch. The store rejects non-contiguous playheads.
        foreach (array_chunk($events, self::BATCH) as $batch) {
            $expected = $batch[0]->playhead() - 1;
            $this->history->append($stream, self::operation($context, $stream, $expected), $expected, $context, $batch);
        }
    }

    /** The command's receipt for one stream batch; a retry of the same command derives the same receipt. */
    public static function operation(
        #[\SensitiveParameter] EventContext $context,
        StreamReference $stream,
        int $expectedVersion,
    ): EntityId {
        if ($context->correlation === null) {
            throw new InvalidArgumentException('A command correlation is required.');
        }
        return DerivedIdentity::from(
            $context->correlation,
            'sis.financial_receipt:' . $stream->type . ':' . $stream->aggregateId . ':' . $expectedVersion,
        );
    }

    /**
     * Whether a stored financial event carries a receipt this writer could have produced.
     * Receipts recorded before command batching used each event's own identity and remain valid history.
     */
    public static function recordedBy(StoredEvent $stored, StreamReference $stream, ?StoredEvent $previous): bool
    {
        $operation = $stored->operation?->value;
        if ($operation === null || $stored->context->correlation === null) {
            return false;
        }
        $expected = $stored->event->playhead() - 1;
        if ($operation === (string) $stored->event->eventId()) {
            return true;
        }
        if ($previous !== null && $previous->operation?->value === $operation) {
            return true;
        }
        return $operation === self::operation($stored->context, $stream, $expected)->value;
    }

    /** Selected command/review reads share one allowance through the same protected journal. */
    public function readForWrite(AggregateId $id, HistoryReadBudget $budget): EventStream
    {
        $stream = $this->schemas->streamFor($id);
        if (!in_array($stream->type, ['student_account', 'billing_rule', 'journal'], true)) {
            throw new LogicException('A financial event stream is required.');
        }
        $events = [];
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                $events[] = $stored->event;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return new EventStream($id, $events);
    }
}
