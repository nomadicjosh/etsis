<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\IsirActionWasRecorded;
use Domain\Aid\IsirApplication;
use Domain\Aid\Repository\IsirRepository;
use Domain\Aid\ValueObject\IsirApplicationId;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Aid\ValueObject\IsirVerification;
use Domain\Aid\ValueObject\IsirExclusion;
use Domain\Aid\ValueObject\IsirResolution;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

/** Source observations and reasoned decisions use the existing protected journal. */
final readonly class IsirLedger
{
    public function __construct(public IsirRepository $records, private HistoricalEventStore $history)
    {
    }
    public function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new IsirApplicationId($id->value), 'isir_application');
    }

    public function verifyOperation(EntityId $operation): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
    }

    private static function reduce(array $s, string $action, array $d): array
    {
        if (in_array($action, IsirExclusion::ACTIONS, true)) {
            return IsirExclusion::apply($s, $action, $d);
        }
        if (in_array($action, IsirResolution::ACTIONS, true)) {
            return IsirResolution::apply($s, $action, $d);
        }
        if (in_array($action, ['matched', 'unmatched'], true)) {
            $s = IsirExclusion::invalidate($s);
        }
        if (in_array($action, IsirVerification::ACTIONS, true)) {
            if (isset($s['resolution'])) {
                $s['resolution']['current_clearance'] = null;
            }
            return IsirVerification::apply($s, $action, $d);
        }
        if ($action === 'received') {
            if (
                isset($s['transactions'][$d['number']]) ||
                ($s['transactions'] !== [] && ($s['person_uuid'] !== $d['person_uuid'] ||
                    $s['school_code'] !== $d['school_code']))
            ) {
                throw new CorruptHistoryException();
            }
            foreach ($s['transactions'] as $old) {
                if ($old['transaction_uuid'] === $d['transaction_uuid']) {
                    throw new CorruptHistoryException();
                }
            }
            $s['transactions'][$d['number']] = $d;
            $s['person_uuid'] = $d['person_uuid'];
            $s['school_code'] = $d['school_code'];
            if ($d['number'] > $s['latest']) {
                $s = IsirExclusion::invalidate($s);
                if (isset($s['resolution'])) {
                    $s['resolution']['current_clearance'] = null;
                }
                $s['latest'] = $d['number'];
                $s['disposition'] = 'pending';
                if (isset($s['verification'])) {
                    $s['verification']['current_result'] = null;
                }
            }
        } elseif ($action === 'matched') {
            if (isset($s['resolution'])) {
                $s['resolution']['current_clearance'] = null;
            }
            $s['person'] = $d;
            $s['disposition'] = 'pending';
            if (isset($s['verification'])) {
                $s['verification']['current_result'] = null;
            }
        } elseif ($action === 'unmatched') {
            if (isset($s['resolution'])) {
                $s['resolution']['current_clearance'] = null;
            }
            if ($s['person'] === null) {
                throw new CorruptHistoryException();
            }
            $s['person'] = null;
            $s['disposition'] = 'pending';
            if (isset($s['verification'])) {
                $s['verification']['current_result'] = null;
            }
        } elseif ($action === 'reviewed') {
            $latest = $s['transactions'][$s['latest']] ?? null;
            if (
                ($s['person'] === null && $d['disposition'] === 'reviewed') || $latest === null ||
                $d['transaction_uuid'] !== $latest['transaction_uuid'] ||
                ($d['disposition'] === 'reviewed' && !IsirResolution::summary($s)['intake_ready'])
            ) {
                throw new CorruptHistoryException();
            }
            if (
                isset($d['coordination']) && ($d['coordination']['target_id'] !== IsirSchema::id($latest)->value ||
                $d['coordination']['person_id'] !== ($s['person']['person_id'] ?? null))
            ) {
                throw new CorruptHistoryException();
            }
            $s['disposition'] = $d['disposition'];
        }
        return $s;
    }

    private static function emptyState(): array
    {
        return ['transactions' => [], 'latest' => 0, 'person' => null, 'disposition' => 'pending'];
    }

    public function stateBefore(array $items, int $version): array
    {
        $state = self::emptyState();
        foreach ($items as $item) {
            if ($item['version'] > $version) {
                break;
            }
            $state = self::reduce($state, $item['action'], $item['data']);
        }
        return $state;
    }

    public function load(
        EntityId $id,
        ?HistoryReadBudget $budget = null,
        bool $verifyPeople = true,
        bool $lock = true
    ): ?array {
        $row = $this->records->find($id, $lock);
        $recorded = $this->recorded($id, $budget);
        if (!$lock && $this->records->find($id, false) !== $row) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException();
        }
        if ($recorded === null) {
            if ($row !== null) {
                throw new CorruptHistoryException();
            }
            return null;
        }
        $items = $recorded['history'];
        $last = $items[array_key_last($items)];
        if ($row === null) {
            throw new CorruptHistoryException();
        }
        foreach (self::header($recorded['state'], $recorded['version'], $last['event_id']) as $key => $expected) {
            $actual = in_array($key, ['version', 'latest_transaction'], true) ? (int) $row[$key] : $row[$key];
            if ($actual !== $expected) {
                throw new CorruptHistoryException();
            }
        }
        if (
            $verifyPeople && ((int) ($row['people_indexed'] ?? 0) !== 1 ||
            $this->records->people($id) !== self::people($items))
        ) {
            throw new CorruptHistoryException();
        }
        return $recorded;
    }

    public function recorded(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $budget ??= new HistoryReadBudget(maximumEvents: 300, maximumBytes: 1048576, maximumMilliseconds: 2000);
        $cursor = null;
        $s = self::emptyState();
        $items = [];
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $p = $event->payload();
                if (
                    !$event instanceof IsirActionWasRecorded || (string) $event->aggregateId() !== $id->value ||
                    $event->playhead() !== count($items) + 1 || count($items) >= 300 ||
                    $stored->context->actor === null ||
                    $stored->context->reason === null || $stored->context->origin !== 'command' ||
                    $stored->context->correlation?->value !== $p['operation_id'] ||
                    $stored->operation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([$p['action'], $p['data'], $stored->context->reason])
                ) {
                    throw new CorruptHistoryException();
                }
                IsirApplication::validate($p);
                if ($p['action'] === 'received' && IsirSchema::id($p['data'])->value !== $id->value) {
                    throw new CorruptHistoryException();
                }
                if (
                    $p['action'] === 'received' &&
                    $stored->context->sourceTransactionId !== $p['data']['transaction_uuid']
                ) {
                    throw new CorruptHistoryException();
                }
                if ($items === [] && $p['action'] !== 'received') {
                    throw new CorruptHistoryException();
                }
                $s = self::reduce($s, $p['action'], $p['data']);
                $items[] = ['version' => $event->playhead(), 'event_id' => (string) $event->eventId(),
                    'operation_id' => $p['operation_id'], 'action' => $p['action'], 'data' => $p['data'],
                    'actor_id' => $stored->context->actor->value, 'reason' => $stored->context->reason,
                    'recorded_at' => $stored->recordedAt->format('Y-m-d\TH:i:s\Z')];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return $items === [] ? null : [
            'id' => $id->value, 'version' => count($items), 'state' => $s, 'history' => $items,
        ];
    }

    public static function header(array $state, int $version, string $eventId): array
    {
        return ['version' => $version, 'event_id' => $eventId, 'source_hash' => LedgerSchema::hash($state),
            'latest_transaction' => $state['latest'], 'person_id' => $state['person']['person_id'] ?? null,
            'disposition' => $state['disposition']];
    }

    public static function people(array $history): array
    {
        $ids = [];
        foreach ($history as $item) {
            if ($item['action'] === 'matched') {
                $ids[] = $item['data']['person_id'];
            }
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);
        return $ids;
    }

    public function record(EntityId $id, string $action, array $data, ?array $prior, EventContext $context): array
    {
        IsirSchema::action($action, $data);
        $expected = $prior['version'] ?? 0;
        if ($expected >= 300 || ($expected === 0 && $action !== 'received')) {
            throw new \InvalidArgumentException('The ISIR application requires administrative history review.');
        }
        $state = self::reduce($prior['state'] ?? self::emptyState(), $action, $data);
        $event = IsirActionWasRecorded::occur(
            new IsirApplicationId($id->value),
            ['action' => $action, 'data' => $data, 'operation_id' => $context->correlation->value,
                'intent' => LedgerSchema::hash([$action, $data, $context->reason])],
            ['__aggregate_type' => 'isir_application']
        )->withPlayhead($expected + 1);
        $this->history->append($this->stream($id), $context->correlation, $expected, $context, [$event]);
        $this->records->save(
            $id,
            self::header($state, $expected + 1, (string) $event->eventId()) + ['people_indexed' => 0],
            $expected,
        );
        $this->records->indexPeople($id, self::people([
            ...($prior['history'] ?? []), ['action' => $action, 'data' => $data],
        ]));
        return ['id' => $id->value, 'version' => $expected + 1, 'event_id' => (string) $event->eventId()];
    }
}
