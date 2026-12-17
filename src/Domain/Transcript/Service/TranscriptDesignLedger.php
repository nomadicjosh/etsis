<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Event\TranscriptDesignWasPublished;
use Domain\Transcript\Repository\TranscriptDesignRepository;
use Domain\Transcript\ValueObject\TranscriptDesignId;

final readonly class TranscriptDesignLedger
{
    public function __construct(
        public TranscriptDesignRepository $records,
        private HistoricalEventStore $history,
    ) {
    }

    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(
            new TranscriptDesignId($id->value),
            "transcript_design",
        );
    }

    public function load(
        EntityId $id,
        ?HistoryReadBudget $budget = null,
    ): ?array {
        $budget ??= new HistoryReadBudget(
            maximumEvents: 64,
            maximumBytes: 8388608,
            maximumMilliseconds: 2000,
        );
        $cursor = null;
        $through = null;
        $items = [];
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            $through ??= $page->throughVersion;
            if ($through !== $page->throughVersion) {
                throw new CorruptHistoryException();
            }
            foreach ($page->events as $stored) {
                $p = $stored->event->payload();
                $c = $stored->context;
                if (
                    !($stored->event instanceof TranscriptDesignWasPublished) ||
                    count($items) >= 64 ||
                    $stored->event->playhead() !== count($items) + 1 ||
                    (string) $stored->event->aggregateId() !== $id->value ||
                    $c->actor === null ||
                    $c->reason === null ||
                    $c->origin !== "command" ||
                    $stored->operation?->value !== $p["operation_id"] ||
                    $c->correlation?->value !== $p["operation_id"] ||
                    $p["intent"] !==
                        LedgerSchema::hash([
                            $p["definition"],
                            $c->reason,
                            $p["basis_hash"],
                        ]) ||
                    ($items !== [] &&
                        $items[0]["definition"]["code"] !==
                            $p["definition"]["code"])
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = [
                    "version" => $stored->event->playhead(),
                    "event_id" => (string) $stored->event->eventId(),
                    "definition" => $p["definition"],
                    "operation_id" => $p["operation_id"],
                    "actor_id" => $c->actor->value,
                    "reason" => $c->reason,
                    "basis_hash" => $p["basis_hash"],
                    "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                ];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($through !== count($items)) {
            throw new CorruptHistoryException();
        }
        $row = $this->records->find($id);
        if ($row === null && $items === []) {
            return null;
        }
        $last =
        $items[array_key_last($items)] ??
        throw new CorruptHistoryException();
        if (
            $row === null ||
            (int) $row["version"] !== count($items) ||
            $row["event_id"] !== $last["event_id"] ||
            $row["code"] !== $last["definition"]["code"] ||
            (int) $row["active"] !== (int) $last["definition"]["active"] ||
            $row["source_hash"] !== LedgerSchema::hash($last["definition"])
        ) {
            throw new CorruptHistoryException();
        }
        return ["id" => $id->value] + $last + ["history" => $items];
    }

    public function assertOperation(EntityId $operation): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
    }

    public function record(
        EntityId $id,
        #[\SensitiveParameter] array $definition,
        int $expected,
        string $basis,
        EventContext $context,
    ): array {
        $event = TranscriptDesignWasPublished::occur(
            $this->stream($id)->aggregateId,
            [
                "definition" => $definition,
                "operation_id" => $context->correlation->value,
                "basis_hash" => $basis,
                "intent" => LedgerSchema::hash([
                    $definition,
                    $context->reason,
                    $basis,
                ]),
            ],
            ["__aggregate_type" => "transcript_design"],
        )->withPlayhead($expected + 1);
        $this->history->append(
            $this->stream($id),
            $context->correlation,
            $expected,
            $context,
            [$event],
        );
        $this->records->save(
            $id,
            [
                "version" => $expected + 1,
                "code" => $definition["code"],
                "active" => (int) $definition["active"],
                "event_id" => (string) $event->eventId(),
                "source_hash" => LedgerSchema::hash($definition),
            ],
            $expected,
        );
        return [
            "id" => $id->value,
            "version" => $expected + 1,
            "event_id" => (string) $event->eventId(),
        ];
    }
}
