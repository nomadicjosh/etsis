<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\PellOverpaymentWasAssessed;
use Domain\Aid\Repository\PellOverpaymentRepository;
use Domain\Aid\ValueObject\PellOverpaymentId;
use Domain\Aid\ValueObject\PellOverpaymentRules;
use Domain\Aid\ValueObject\PellOverpaymentNotices;
use Domain\Aid\ValueObject\PellRepaymentEvidence;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

final readonly class PellOverpaymentLedger
{
    public function __construct(public PellOverpaymentRepository $records, private HistoricalEventStore $history)
    {
    }

    public static function id(EntityId $student, int $year): EntityId
    {
        return DerivedIdentity::from($student, 'sis.pell_overpayment:' . $year);
    }

    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new PellOverpaymentId($id->value), 'pell_overpayment');
    }

    public function load(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $row = $this->records->find($id);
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
                    !($event instanceof PellOverpaymentWasAssessed) || count($items) >= 64 ||
                    (string) $event->aggregateId() !== $id->value || $event->playhead() !== count($items) + 1 ||
                    $context->actor === null || $context->reason === null || $context->origin !== 'command' ||
                    $context->correlation?->value !== $payload['operation_id'] ||
                    $payload['intent'] !== LedgerSchema::hash([
                        $payload['definition'], $context->reason, $payload['basis_hash'], $payload['input_hash'],
                    ])
                ) {
                    throw new CorruptHistoryException();
                }
                PellOverpaymentRules::transition($before, $payload['definition']);
                PellOverpaymentNotices::verifyHistory(
                    $items,
                    $payload['definition'],
                    $context->effectiveAt->format('Y-m-d')
                );
                PellRepaymentEvidence::verifyHistory(
                    $items,
                    $payload['definition'],
                    $context->effectiveAt->format('Y-m-d')
                );
                $before = $payload['definition'];
                if (
                    $id->value !== self::id(
                        new EntityId($before['student_id']),
                        $before['year']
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
        if ($row === null && $items === []) {
            return null;
        }
        if ($row === null || $items === []) {
            throw new CorruptHistoryException();
        }
        $last = $items[count($items) - 1];
        foreach (self::header($before, $last['version'], $last['event_id']) as $key => $expected) {
            $actual = in_array($key, ['version', 'year'], true) ? (int) $row[$key] : $row[$key];
            if ($actual !== $expected) {
                throw new CorruptHistoryException();
            }
        }
        return ['id' => $id->value, 'version' => $last['version'], 'definition' => $before, 'history' => $items];
    }

    private static function header(array $definition, int $version, string $event): array
    {
        return [
            'version' => $version, 'event_id' => $event, 'source_hash' => LedgerSchema::hash($definition),
            'student_id' => $definition['student_id'], 'year' => $definition['year'],
            'status' => $definition['withdrawn'] ? 'withdrawn' : $definition['result']['status'],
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
        $event = PellOverpaymentWasAssessed::occur(
            $this->stream($id)->aggregateId,
            ['definition' => $definition, 'operation_id' => $context->correlation->value,
                'basis_hash' => $basis, 'input_hash' => $inputHash,
                'intent' => LedgerSchema::hash([$definition, $context->reason, $basis, $inputHash])],
            ['__aggregate_type' => 'pell_overpayment']
        )->withPlayhead($version + 1);
        $this->history->append($this->stream($id), $context->correlation, $version, $context, [$event]);
        $this->records->save($id, self::header($definition, $version + 1, (string) $event->eventId()), $version);
        return ['id' => $id->value, 'version' => $version + 1, 'event_id' => (string) $event->eventId()];
    }
}
