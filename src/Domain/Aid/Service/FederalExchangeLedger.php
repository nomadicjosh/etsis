<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\FederalExchangeWasRecorded;
use Domain\Aid\Repository\FederalExchangeRepository;
use Domain\Aid\ValueObject\FederalExchangeId;
use Domain\Aid\ValueObject\FederalExchangeRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

/** One protected journal. The SQL row only routes and reserves an external Document ID. */
final readonly class FederalExchangeLedger
{
    public function __construct(
        public FederalExchangeRepository $records,
        private HistoricalEventStore $history,
    ) {
    }

    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(
            new FederalExchangeId($id->value),
            "federal_exchange",
        );
    }

    public function load(
        EntityId $id,
        ?HistoryReadBudget $budget = null,
    ): ?array {
        $row = $this->records->find($id);
        $budget ??= new HistoryReadBudget(
            maximumEvents: 64,
            maximumBytes: 2097152,
            maximumMilliseconds: 2000,
        );
        $cursor = null;
        $items = [];
        $state = null;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $p = $event->payload();
                $c = $stored->context;
                if (
                    !($event instanceof FederalExchangeWasRecorded) ||
                    (string) $event->aggregateId() !== $id->value ||
                    count($items) >= 64 ||
                    $event->playhead() !== count($items) + 1 ||
                    $c->actor === null ||
                    $c->reason === null ||
                    $c->origin !== "command" ||
                    $c->correlation?->value !== $p["operation_id"] ||
                    $p["intent"] !==
                        LedgerSchema::hash([
                            $p["action"],
                            $c->reason,
                            $p["basis_hash"],
                            $p["input_hash"],
                        ])
                ) {
                    throw new CorruptHistoryException();
                }
                $position = [
                    "version" => $event->playhead(),
                    "event_id" => (string) $event->eventId(),
                    "actor_id" => $c->actor->value,
                    'on' => $c->effectiveAt->format('Y-m-d'),
                    'effective_at' => $c->effectiveAt->format(DATE_ATOM),
                    "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                ];
                if (
                    $p['action']['kind'] === 'resolve_rejection' &&
                    ($p['action']['basis']['rejected']['event_id'] !== ($items[count($items) - 1]['event_id'] ?? null))
                ) {
                    throw new CorruptHistoryException();
                }
                if (
                    in_array($p['action']['kind'], ['reconcile_web', 'reconcile_correction'], true) &&
                    $p['action']['basis']['root']['event_id'] !== ($items[count($items) - 1]['event_id'] ?? null)
                ) {
                    throw new CorruptHistoryException();
                }
                try {
                    $state = FederalExchangeRules::apply(
                        $state,
                        $p["action"],
                        $position,
                    );
                } catch (\Throwable) {
                    throw new CorruptHistoryException();
                }
                if ($state["request"]["file"]["id"] !== $id->value) {
                    throw new CorruptHistoryException();
                }
                $items[] = $position + [
                    "action" => $p["action"],
                    "operation_id" => $p["operation_id"],
                    "basis_hash" => $p["basis_hash"],
                    "input_hash" => $p["input_hash"],
                    "reason" => $c->reason,
                ];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($row === null && $state === null) {
            return null;
        }
        if ($row === null || $state === null) {
            throw new CorruptHistoryException();
        }
        $last = $items[count($items) - 1];
        foreach (
            self::header($state, $last["version"], $last["event_id"]) as $key => $value
        ) {
            $actual = in_array($key, ["year", "version"], true) ? (int) $row[$key] : $row[$key];
            if ($actual !== $value) {
                throw new CorruptHistoryException();
            }
        }
        return [
            "id" => $id->value,
            "version" => $last["version"],
            "state" => $state,
            "history" => $items,
        ];
    }

    private static function header(
        array $state,
        int $version,
        string $event,
    ): array {
        $r = $state["request"];
        return [
            "version" => $version,
            "event_id" => $event,
            "source_hash" => LedgerSchema::hash($state),
            "award_id" => $r["award"]["id"],
            "student_id" => $r["student_id"],
            "year" => $r["year"],
            "document_id" => $r["file"]["external_id"],
            "status" => $state["status"],
        ];
    }

    public function record(
        EntityId $id,
        #[\SensitiveParameter] array $action,
        int $version,
        string $basis,
        string $inputHash,
        EventContext $context,
    ): array {
        $before = $this->load($id);
        if ($version < 0 || $version >= 64 || ($before["version"] ?? 0) !== $version) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException();
        }
        if ($action['kind'] === 'prepare' && $action['request']['file']['id'] !== $id->value) {
            throw new \InvalidArgumentException();
        }
        if (
            $action['kind'] === 'resolve_rejection' &&
            $action['basis']['rejected']['event_id'] !==
                ($before['history'][count($before['history']) - 1]['event_id'] ?? null)
        ) {
            throw new \InvalidArgumentException();
        }
        if (
            in_array($action['kind'], ['reconcile_web', 'reconcile_correction'], true) &&
            $action['basis']['root']['event_id'] !==
                ($before['history'][count($before['history']) - 1]['event_id'] ?? null)
        ) {
            throw new \InvalidArgumentException();
        }
        $event = FederalExchangeWasRecorded::occur(
            $this->stream($id)->aggregateId,
            [
                "action" => $action,
                "operation_id" => $context->correlation->value,
                "basis_hash" => $basis,
                "input_hash" => $inputHash,
                "intent" => LedgerSchema::hash([
                    $action,
                    $context->reason,
                    $basis,
                    $inputHash,
                ]),
            ],
            ["__aggregate_type" => "federal_exchange"],
        )->withPlayhead($version + 1);
        // Validate before appending; authoritative receipt timestamps come from the stored event.
        $position = [
            "version" => $version + 1,
            "event_id" => (string) $event->eventId(),
            "actor_id" => $context->actor->value,
            'on' => $context->effectiveAt->format('Y-m-d'),
            'effective_at' => $context->effectiveAt->format(DATE_ATOM),
            "recorded_at" => $context->effectiveAt->format(DATE_ATOM),
        ];
        FederalExchangeRules::apply(
            $before["state"] ?? null,
            $action,
            $position,
        );
        $this->history->append(
            $this->stream($id),
            $context->correlation,
            $version,
            $context,
            [$event],
        );
        $stored = $this->history->latest($this->stream($id));
        if (
            $stored === null ||
            (string) $stored->event->eventId() !== (string) $event->eventId() ||
            $stored->event->playhead() !== $version + 1
        ) {
            throw new CorruptHistoryException();
        }
        $position["recorded_at"] = $stored->recordedAt->format(DATE_ATOM);
        $state = FederalExchangeRules::apply(
            $before["state"] ?? null,
            $action,
            $position,
        );
        $this->records->save(
            $id,
            self::header($state, $version + 1, (string) $event->eventId()),
            $version,
        );
        return [
            "id" => $id->value,
            "version" => $version + 1,
            "event_id" => (string) $event->eventId(),
        ];
    }
}
