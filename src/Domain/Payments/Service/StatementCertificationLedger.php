<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Event\StatementCertificationWasRecorded;
use Domain\Payments\ValueObject\StatementCertificationId;
use Domain\Payments\ValueObject\StatementCloseRules;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

/** Deterministically addressed protected history; no separate projection or competing journal. */
final readonly class StatementCertificationLedger
{
    public function __construct(private HistoricalEventStore $history)
    {
    }

    public function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new StatementCertificationId($id->value), 'statement_certification');
    }

    public function load(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $budget ??= new HistoryReadBudget(maximumEvents: 64, maximumBytes: 8388608, maximumMilliseconds: 2000);
        $items = [];
        $cursor = null;
        $prior = null;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $p = $event->payload();
                $d = $p['definition'];
                $c = $stored->context;
                if (
                    !($event instanceof StatementCertificationWasRecorded) ||
                    $event->playhead() !== count($items) + 1 ||
                    count($items) >= 64 || StatementCloseRules::id($d['payout'])->value !== $id->value ||
                    (string) $event->aggregateId() !== $id->value || $c->origin !== 'command' ||
                    $stored->operation?->value !== $p['operation_id'] ||
                    $c->actor === null || $c->reason === null || $c->correlation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([$d, $c->reason, $p['input_hash']]) ||
                    ($prior === null && $d['action'] !== 'certify') ||
                    ($prior !== null && ($d['action'] === $prior['action'] ||
                        LedgerSchema::hash($d['payout']) !== LedgerSchema::hash($prior['payout'])))
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = ['version' => $event->playhead(), 'event_id' => (string) $event->eventId(),
                    'definition' => $d, 'operation_id' => $p['operation_id'], 'reason' => $c->reason,
                    'input_hash' => $p['input_hash'], 'actor_id' => $c->actor->value,
                    'recorded_at' => $stored->recordedAt->format(DATE_ATOM)];
                $prior = $d;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return $items === [] ? null : ['id' => $id->value, 'version' => count($items),
            'definition' => $prior, 'history' => $items];
    }

    public function record(
        EntityId $id,
        #[\SensitiveParameter] array $d,
        int $expected,
        string $inputHash,
        EventContext $context,
    ): array {
        $old = $this->load($id);
        $size = strlen(json_encode($d, JSON_THROW_ON_ERROR)) + 4096;
        foreach ($old['history'] ?? [] as $h) {
            $size += strlen(json_encode($h['definition'], JSON_THROW_ON_ERROR)) + 4096;
        }
        if ($size > 7000000 || $expected >= 64) {
            throw new HistoryReadLimitException();
        }
        $event = StatementCertificationWasRecorded::occur(
            $this->stream($id)->aggregateId,
            ['definition' => $d, 'operation_id' => $context->correlation->value,
                'input_hash' => $inputHash, 'intent' => LedgerSchema::hash([$d, $context->reason, $inputHash])],
            ['__aggregate_type' => 'statement_certification']
        )->withPlayhead($expected + 1);
        $this->history->append($this->stream($id), $context->correlation, $expected, $context, [$event]);
        return ['id' => $id->value, 'version' => $expected + 1];
    }
}
