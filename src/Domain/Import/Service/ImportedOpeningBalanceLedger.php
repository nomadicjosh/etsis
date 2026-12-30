<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Import\ImportedOpeningBalanceRecord;
use Domain\Import\ValueObject\ImportedOpeningBalanceRecordId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

/** The imported opening balance streams in the one protected event table. */
final readonly class ImportedOpeningBalanceLedger
{
    public function __construct(
        private HistoricalEventStore $history,
        private Clock $clock,
    ) {
    }

    public function load(EntityId $record): ImportedOpeningBalanceRecord
    {
        $budget = new HistoryReadBudget(maximumBytes: 1048576, maximumMilliseconds: 5000);
        $root = ImportedOpeningBalanceRecord::root(new ImportedOpeningBalanceRecordId($record->value));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($record), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($root->playhead() !== $page->throughVersion) {
            throw new CorruptHistoryException();
        }
        return $root;
    }

    /**
     * Appends one event under the expected version; recorded now, by this actor, with the reason given.
     * @param class-string<\Codefy\Domain\EventSourcing\AggregateChanged> $class
     * @param array<string,mixed> $payload
     */
    public function append(
        ImportedOpeningBalanceRecord $root,
        string $class,
        array $payload,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): DomainEvent {
        $record = new EntityId((string) $root->aggregateId());
        $version = $root->playhead();
        $event = $class::occur(
            new ImportedOpeningBalanceRecordId($record->value),
            $payload,
            ['__aggregate_type' => ImportedOpeningBalanceRecord::STREAM],
        )->withPlayhead($version + 1);
        $root->acceptHistorical($event);
        $previous = $payload['previous_decision_id'] ?? null;
        $this->history->append(
            $this->stream($record),
            $operation,
            $version,
            new EventContext(
                $actor,
                $this->clock->now(),
                $operation,
                $previous === null ? null : new EntityId($previous),
                $reason,
            ),
            [$event],
        );
        return $event;
    }

    private function stream(EntityId $record): StreamReference
    {
        return new StreamReference(
            new ImportedOpeningBalanceRecordId($record->value),
            ImportedOpeningBalanceRecord::STREAM,
        );
    }
}
