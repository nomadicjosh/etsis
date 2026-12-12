<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Closure;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Event\ProcessorSettlementWasRecorded;
use Domain\Payments\Repository\SettlementRepository;
use Domain\Payments\ValueObject\ProcessorSettlementId;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

/** A reconstructible current header; all accepted provider/accounting facts remain in the one journal. */
final readonly class SettlementLedger
{
    public function __construct(
        public SettlementRepository $records,
        private HistoricalEventStore $history,
    ) {
    }

    public function stream(EntityId $id): StreamReference
    {
        return new StreamReference(
            new ProcessorSettlementId($id->value),
            "processor_settlement",
        );
    }

    public function load(EntityId $id, ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null): ?array
    {
        $row = $this->records->find($id);
        $stored = $this->history->latest($this->stream($id));
        if ($row === null && $stored === null) {
            return null;
        }
        $p = $stored?->event->payload();
        $d = $p["definition"] ?? null;
        if (
            $row === null ||
            $stored === null ||
            !($stored->event instanceof ProcessorSettlementWasRecorded) ||
            (int) $row["version"] !== $stored->event->playhead() ||
            $row["event_id"] !== (string) $stored->event->eventId() ||
            $row["source_hash"] !== LedgerSchema::hash($d) ||
            $row["currency"] !== $d["source"]["currency"] ||
            $row["kind"] !== $d["source"]["kind"] ||
            $row["journal_id"] !== $d["journal_id"] ||
            (int) $row["version"] < 1 ||
            (int) $row["version"] > 64 ||
            $d["action"] !==
                ((int) $row["version"] % 2 === 1 ? "reconcile" : "correct") ||
            $row["state"] !== $d["action"] ||
            SettlementSchema::id($d["source"])->value !== $id->value ||
            $stored->context->origin !== "command" ||
            $stored->context->actor === null ||
            $stored->context->correlation?->value !== $p["operation_id"] ||
            $p["intent"] !== LedgerSchema::hash([$d, $stored->context->reason])
        ) {
            throw new CorruptHistoryException();
        }
        if (isset($d['existing_journal'])) {
            $this->links()->verify($d, $budget, context: $stored->context);
        }
        return [
            "id" => $id->value,
            "version" => (int) $row["version"],
            "event_id" => $row["event_id"],
            "definition" => $d,
            "reason" => $stored->context->reason,
            "actor_id" => $stored->context->actor->value,
            "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
        ];
    }

    public function links(): ProcessorJournalLinks
    {
        return new ProcessorJournalLinks($this->records, $this->history);
    }

    public function history(
        EntityId $id,
        ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null,
        ?Closure $verify = null,
    ): array {
        $budget ??= new \Domain\Shared\EventSourcing\HistoryReadBudget(
            maximumEvents: 64,
            maximumBytes: 1048576,
            maximumMilliseconds: 1500,
        );
        $cursor = null;
        $items = [];
        $prior = null;
        $first = null;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $p = $stored->event->payload();
                $d = $p["definition"];
                $first ??= $d["source"];
                $n = count($items) + 1;
                if (
                    !(
                        $stored->event instanceof ProcessorSettlementWasRecorded
                    ) ||
                    $stored->event->playhead() !== $n || $n > 64 ||
                    $d["action"] !== ($n % 2 === 1 ? "reconcile" : "correct") ||
                    LedgerSchema::hash($first) !==
                        LedgerSchema::hash($d["source"]) ||
                    SettlementSchema::id($d["source"])->value !== $id->value ||
                    $stored->context->actor === null ||
                    $stored->context->origin !== "command" ||
                    $stored->context->correlation?->value !==
                        $p["operation_id"] ||
                    $p["intent"] !==
                        LedgerSchema::hash([$d, $stored->context->reason])
                ) {
                    throw new CorruptHistoryException();
                }
                if ($d["action"] === "correct") {
                    if ($d["reverses"] !== $items[$n - 2]["event_id"]) {
                        throw new CorruptHistoryException();
                    }
                    $a = $prior;
                    $b = $d;
                    foreach (
                        ["posted_on", "journal_id", "action", "reverses"] as $field
                    ) {
                        unset($a[$field], $b[$field]);
                    }
                    if (LedgerSchema::hash($a) !== LedgerSchema::hash($b)) {
                        throw new CorruptHistoryException();
                    }
                }
                $items[] = [
                    "version" => $n,
                    "event_id" => (string) $stored->event->eventId(),
                    "action" => $d["action"],
                    "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                    "posted_on" => $d["posted_on"],
                    "journal_id" => $d["journal_id"],
                    ...(isset($d['existing_journal']) ? ['existing_journal' => $d['existing_journal']] : []),
                    "reason" => $stored->context->reason,
                ];
                $verify?->__invoke($stored);
                $prior = $d;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return $items;
    }

    public function record(
        EntityId $id,
        array $d,
        int $expected,
        EventContext $context,
    ): array {
        $stream = $this->stream($id);
        $event = ProcessorSettlementWasRecorded::occur(
            $stream->aggregateId,
            [
                "definition" => $d,
                "operation_id" => $context->correlation->value,
                "intent" => LedgerSchema::hash([$d, $context->reason]),
            ],
            ["__aggregate_type" => $stream->type],
        )->withPlayhead($expected + 1);
        $this->history->append(
            $stream,
            $context->correlation,
            $expected,
            $context,
            [$event],
        );
        $this->records->save(
            $id,
            [
                "version" => $expected + 1,
                "event_id" => (string) $event->eventId(),
                "source_hash" => LedgerSchema::hash($d),
                "currency" => $d["source"]["currency"],
                "kind" => $d["source"]["kind"],
                "state" => $d["action"],
                "journal_id" => $d["journal_id"],
            ],
            $expected,
        );
        return [
            "id" => $id->value,
            "event_id" => (string) $event->eventId(),
            "definition" => $d,
        ];
    }
}
