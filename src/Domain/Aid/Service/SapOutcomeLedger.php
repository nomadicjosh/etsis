<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\SapOutcomeWasRecorded;
use Domain\Aid\Repository\SapOutcomeRepository;
use Domain\Aid\ValueObject\SapOutcomeId;
use Domain\Aid\ValueObject\SapOutcomeRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

final readonly class SapOutcomeLedger
{
    public function __construct(public SapOutcomeRepository $records, private HistoricalEventStore $history)
    {
    }

    public static function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new SapOutcomeId($id->value), 'sap_outcome');
    }

    public static function studentId(EntityId $pursuit): EntityId
    {
        return DerivedIdentity::from($pursuit, 'sis.sap_outcome');
    }

    public function verifyOperation(EntityId $operation): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
    }

    public function load(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $row = $this->records->find($id);
        $budget ??= new HistoryReadBudget(maximumEvents: 128, maximumBytes: 2097152, maximumMilliseconds: 2000);
        $result = $this->replay($id, $budget);
        if ($row === null && $result === null) {
            return null;
        }
        if ($row === null || $result === null) {
            throw new CorruptHistoryException();
        }
        foreach ($result['header'] as $key => $value) {
            $actual = is_int($value) ? (int) $row[$key] : $row[$key];
            if ($actual !== $value) {
                throw new CorruptHistoryException();
            }
        }
        unset($result['header']);
        return $result;
    }

    /** Internal protected replay for projection recovery. */
    public function replay(EntityId $id, HistoryReadBudget $budget, ?\Closure $observe = null): ?array
    {
        $cursor = null;
        $items = [];
        $old = null;
        do {
            $page = $budget->page($this->history, self::stream($id), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $p = $event->payload();
                $context = $stored->context;
                if (
                    !($event instanceof SapOutcomeWasRecorded) || count($items) >= 128 ||
                    (string) $event->aggregateId() !== $id->value || $event->playhead() !== count($items) + 1 ||
                    $context->actor === null || $context->reason === null || $context->origin !== 'command' ||
                    $context->correlation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([
                        $p['definition'], $context->reason, $p['basis_hash'], $p['input_hash'],
                    ])
                ) {
                    throw new CorruptHistoryException();
                }
                SapOutcomeRules::validate($p['definition']);
                $old = SapOutcomeRules::apply($old, $p['definition'], $event->playhead());
                if (
                    in_array(
                        $p['definition']['kind'],
                        ['acknowledgment',
                        ...\Domain\Aid\ValueObject\SapAppealRules::OWNER_TYPES],
                        true
                    ) &&
                     $p['definition']['owner_id'] !== $context->actor->value
                ) {
                    throw new CorruptHistoryException();
                }
                if ($id->value !== self::studentId(new EntityId($old['decision']['pursuit_id']))->value) {
                    throw new CorruptHistoryException();
                }
                $observe?->__invoke($stored);
                $items[] = ['version' => $event->playhead(), 'event_id' => (string) $event->eventId(),
                    'definition' => $p['definition'], 'actor_id' => $context->actor->value,
                         'reason' => $context->reason,
                    'operation_id' => $p['operation_id'], 'basis_hash' => $p['basis_hash'],
                        'input_hash' => $p['input_hash'],
                    'recorded_at' => $stored->recordedAt->format(DATE_ATOM)];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if (count($items) !== $page->throughVersion) {
            throw new CorruptHistoryException();
        }
        if ($items === []) {
            return null;
        }
        $last = $items[array_key_last($items)];
        return ['id' => $id->value, 'version' => $last['version'], 'state' => $old, 'history' => $items,
            'header' => self::header($old, $last['version'], $last['event_id'])];
    }

    private static function header(array $d, int $version, string $event): array
    {
        $decision = $d['decision'];
        return ['version' => $version, 'event_id' => $event, 'source_hash' => LedgerSchema::hash($d),
            'student_id' => $decision['student_id'], 'pursuit_id' => $decision['pursuit_id'],
            'status' => $d['voided'] ? 'voided' : $decision['outcome'],
            'notice_pending' => (int) SapOutcomeRules::pending($d)];
    }

    public function record(
        EntityId $id,
        array $d,
        int $version,
        string $basis,
        string $inputHash,
        EventContext $context
    ): array {
        $event = SapOutcomeWasRecorded::occur(
            self::stream($id)->aggregateId,
            ['definition' => $d, 'operation_id' => $context->correlation->value,
                'basis_hash' => $basis, 'input_hash' => $inputHash,
                'intent' => LedgerSchema::hash([$d, $context->reason, $basis, $inputHash])],
            ['__aggregate_type' => 'sap_outcome']
        )->withPlayhead($version + 1);
        $old = $this->load($id);
        $this->history->append(self::stream($id), $context->correlation, $version, $context, [$event]);
        $state = SapOutcomeRules::apply($old['state'] ?? null, $d, $version + 1);
        $this->records->save($id, self::header($state, $version + 1, (string) $event->eventId()), $version);
        return ['id' => $id->value, 'version' => $version + 1, 'event_id' => (string) $event->eventId()];
    }
}
