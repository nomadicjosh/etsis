<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\EligibilityReviewWasRecorded;
use Domain\Aid\Repository\EligibilityRepository;
use Domain\Aid\ValueObject\EligibilityReviewId;
use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\PellRecalculation;
use Domain\Aid\ValueObject\PellPaymentReconciliation;
use Domain\Aid\ValueObject\PellInstitutionalCorrection;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

final readonly class EligibilityLedger
{
    public function __construct(public EligibilityRepository $records, private HistoricalEventStore $history)
    {
    }

    public static function id(EntityId $pursuit, int $year, EntityId $period): EntityId
    {
        return DerivedIdentity::from($pursuit, 'sis.aid_eligibility:' . $year . ':' . $period->value);
    }

    public function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new EligibilityReviewId($id->value), 'aid_eligibility');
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
        $before = $recorded['definition'];
        foreach (self::header($before, $last['version'], $last['event_id']) as $key => $expected) {
            $actual = in_array($key, ['version', 'year'], true) ? (int) $row[$key] : $row[$key];
            if ($actual !== $expected) {
                throw new CorruptHistoryException();
            }
        }
        return $recorded;
    }

    public function recorded(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $budget ??= new HistoryReadBudget(maximumEvents: 64, maximumBytes: 2097152, maximumMilliseconds: 2000);
        $cursor = null;
        $items = [];
        $before = null;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $payload = $event->payload();
                $context = $stored->context;
                if (
                    !($event instanceof EligibilityReviewWasRecorded) || count($items) >= 64 ||
                    (string) $event->aggregateId() !== $id->value || $event->playhead() !== count($items) + 1 ||
                    $context->actor === null || $context->reason === null || $context->origin !== 'command' ||
                    $context->correlation?->value !== $payload['operation_id'] ||
                    $stored->operation?->value !== $payload['operation_id'] ||
                    $payload['intent'] !== LedgerSchema::hash([
                        $payload['definition'], $context->reason, $payload['basis_hash'], $payload['input_hash'],
                    ])
                ) {
                    throw new CorruptHistoryException();
                }
                EligibilityRules::transition($before, $payload['definition']);
                PellRecalculation::transition($before, $payload['definition'], $items[count($items) - 1] ?? null);
                PellPaymentReconciliation::transition(
                    $before,
                    $payload['definition'],
                    $items[count($items) - 1] ?? null
                );
                PellInstitutionalCorrection::transition(
                    $before,
                    $payload['definition'],
                    $items[count($items) - 1] ?? null
                );
                $before = $payload['definition'];
                if (
                    $id->value !== self::id(
                        new EntityId($before['pursuit_id']),
                        $before['year'],
                        new EntityId($before['period']['id'])
                    )->value
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = ['version' => $event->playhead(), 'event_id' => (string) $event->eventId(),
                    'definition' => $before, 'actor_id' => $context->actor->value, 'reason' => $context->reason,
                    'operation_id' => $payload['operation_id'], 'basis_hash' => $payload['basis_hash'],
                    'input_hash' => $payload['input_hash'], 'recorded_at' => $stored->recordedAt->format(DATE_ATOM)];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return $items === [] ? null : [
            'id' => $id->value, 'version' => count($items), 'definition' => $before, 'history' => $items,
        ];
    }

    public static function header(array $definition, int $version, string $event): array
    {
        return [
            'version' => $version, 'event_id' => $event, 'source_hash' => LedgerSchema::hash($definition),
            'student_id' => $definition['student_id'], 'pursuit_id' => $definition['pursuit_id'],
            'year' => $definition['year'], 'period_id' => $definition['period']['id'],
            'status' => $definition['voided'] ? 'voided' : $definition['outcome'],
        ];
    }

    public function record(
        EntityId $id,
        array $definition,
        int $version,
        string $basis,
        string $inputHash,
        EventContext $context
    ): array {
        $event = EligibilityReviewWasRecorded::occur(
            $this->stream($id)->aggregateId,
            ['definition' => $definition, 'operation_id' => $context->correlation->value,
                'basis_hash' => $basis, 'input_hash' => $inputHash,
                'intent' => LedgerSchema::hash([$definition, $context->reason, $basis, $inputHash])],
            ['__aggregate_type' => 'aid_eligibility']
        )->withPlayhead($version + 1);
        $this->history->append($this->stream($id), $context->correlation, $version, $context, [$event]);
        $this->records->save($id, self::header($definition, $version + 1, (string) $event->eventId()), $version);
        return ['id' => $id->value, 'version' => $version + 1, 'event_id' => (string) $event->eventId()];
    }
}
