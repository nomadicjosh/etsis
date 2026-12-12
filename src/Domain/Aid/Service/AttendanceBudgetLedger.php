<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\AttendanceBudgetWasRecorded;
use Domain\Aid\Repository\AttendanceBudgetRepository;
use Domain\Aid\ValueObject\AttendanceBudgetId;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

final readonly class AttendanceBudgetLedger
{
    public function __construct(public AttendanceBudgetRepository $records, private HistoricalEventStore $history)
    {
    }
    public function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new AttendanceBudgetId($id->value), 'attendance_budget');
    }
    public static function studentId(EntityId $account, int $year): EntityId
    {
        return DerivedIdentity::from($account, 'sis.attendance_budget:' . $year);
    }
    public function load(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $row = $this->records->find($id);
        $recorded = $this->recorded($id, $budget);
        if ($row === null && $recorded === null) {
            return null;
        }
        if ($row === null || $recorded === null) {
            throw new CorruptHistoryException();
        }
        $last = $recorded['history'][array_key_last($recorded['history'])];
        $expected = self::header($recorded['definition'], $recorded['version'], $last['event_id']);
        foreach ($expected as $key => $value) {
            $actual = in_array($key, ['version', 'year', 'active'], true) ? (int) $row[$key] : $row[$key];
            if ($actual !== $value) {
                throw new CorruptHistoryException();
            }
        }
        return $recorded;
    }

    public function recorded(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $budget ??= new HistoryReadBudget(maximumEvents: 64, maximumBytes: 1048576, maximumMilliseconds: 2000);
        $cursor = null;
        $items = [];
        $old = null;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $p = $event->payload();
                $context = $stored->context;
                if (
                    !($event instanceof AttendanceBudgetWasRecorded) || count($items) >= 64 ||
                    (string) $event->aggregateId() !== $id->value || $event->playhead() !== count($items) + 1 ||
                    $context->actor === null || $context->reason === null || $context->origin !== 'command' ||
                    $context->correlation?->value !== $p['operation_id'] ||
                    $stored->operation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([
                        $p['definition'], $context->reason, $p['basis_hash'], $p['input_hash'],
                    ])
                ) {
                    throw new CorruptHistoryException();
                }
                AttendanceCosts::transition($old, $p['definition']);
                $old = $p['definition'];
                if (
                    $old['kind'] === 'student' && $id->value !== self::studentId(
                        new EntityId($old['account_id']),
                        $old['year'],
                    )->value
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = ['version' => $event->playhead(), 'event_id' => (string) $event->eventId(),
                    'definition' => $old, 'actor_id' => $context->actor->value, 'reason' => $context->reason,
                    'operation_id' => $p['operation_id'], 'basis_hash' => $p['basis_hash'],
                        'input_hash' => $p['input_hash'],
                    'recorded_at' => $stored->recordedAt->format(DATE_ATOM)];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return $items === [] ? null : [
            'id' => $id->value, 'version' => count($items), 'definition' => $old, 'history' => $items,
        ];
    }

    public static function header(array $d, int $version, string $event): array
    {
        return ['version' => $version, 'event_id' => $event, 'source_hash' => LedgerSchema::hash($d),
            'kind' => $d['kind'], 'name' => $d['name'], 'year' => $d['year'], 'term_id' => $d['term']['id'],
            'currency' => $d['currency'], 'active' => (int) $d['active'],
            'account_id' => $d['account_id'] ?? null, 'student_id' => $d['student_id'] ?? null];
    }
    public function record(
        EntityId $id,
        array $d,
        int $version,
        string $basis,
        string $inputHash,
        EventContext $context
    ): array {
        $event = AttendanceBudgetWasRecorded::occur(
            $this->stream($id)->aggregateId,
            ['definition' => $d, 'operation_id' => $context->correlation->value,
                'basis_hash' => $basis, 'input_hash' => $inputHash,
                'intent' => LedgerSchema::hash([$d, $context->reason, $basis, $inputHash])],
            ['__aggregate_type' => 'attendance_budget']
        )->withPlayhead($version + 1);
        $this->history->append($this->stream($id), $context->correlation, $version, $context, [$event]);
        $this->records->save($id, self::header($d, $version + 1, (string) $event->eventId()), $version);
        return ['id' => $id->value, 'version' => $version + 1, 'event_id' => (string) $event->eventId()];
    }
}
