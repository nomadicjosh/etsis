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
use Domain\Transcript\Event\TranscriptCalculationPolicyWasPublished;
use Domain\Transcript\ValueObject\TranscriptCalculationId;

/** Internal publication reader/writer. Callers authorize every use; no student record is changed. */
final readonly class TranscriptCalculationLedger
{
    public const string ID = \Domain\Transcript\TranscriptCalculationPublication::ID;

    public function __construct(private HistoricalEventStore $history)
    {
    }

    private function stream(): StreamReference
    {
        return new StreamReference(new TranscriptCalculationId(self::ID), 'transcript_calculation');
    }

    public static function basis(array $state): string
    {
        return LedgerSchema::hash([$state['version'], $state['publication_id'], $state['definition']]);
    }

    public function state(HistoryReadBudget $budget, ?EntityId $operation = null): array
    {
        $state = ['version' => 0, 'publication_id' => null, 'definition' => [], 'operations' => [], 'identities' => []];
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream(), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $payload = $event->payload();
                $context = $stored->context;
                if (
                    !$event instanceof TranscriptCalculationPolicyWasPublished
                    || $event->playhead() !== $state['version'] + 1
                    || (string) $event->aggregateId() !== self::ID
                    || $context->actor === null || $context->reason === null || $context->effectiveAt === null
                    || $context->origin !== 'command'
                    || $context->correlation?->value !== $payload['operation_id']
                    || $payload['previous_operation_id'] !== $state['publication_id']
                    || $payload['basis_hash'] !== self::basis($state)
                    || $payload['intent'] !== LedgerSchema::hash([
                        $payload['definition'], $context->reason, $payload['basis_hash'],
                    ])
                ) {
                    throw new CorruptHistoryException();
                }
                foreach ($payload['definition'] as $profile) {
                    if (
                        isset($state['identities'][$profile['id']])
                        && $state['identities'][$profile['id']] !== $profile['code']
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $state['identities'][$profile['id']] = $profile['code'];
                }
                $state['version']++;
                $state['publication_id'] = $payload['operation_id'];
                $state['definition'] = $payload['definition'];
                if ($operation?->value === $payload['operation_id']) {
                    $state['operations'][$payload['operation_id']] = [
                        'version' => $state['version'],
                        'actor_id' => $context->actor->value,
                        'basis_hash' => $payload['basis_hash'],
                        'intent' => $payload['intent'],
                        'definition' => $payload['definition'],
                        'reason' => $context->reason,
                        'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
                    ];
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $budget->checkTime();
        return $state;
    }

    public function publish(array $state, array $definition, EventContext $context): void
    {
        $basis = self::basis($state);
        $event = TranscriptCalculationPolicyWasPublished::occur($this->stream()->aggregateId, [
            'definition' => $definition, 'operation_id' => $context->correlation->value,
            'previous_operation_id' => $state['publication_id'], 'basis_hash' => $basis,
            'intent' => LedgerSchema::hash([$definition, $context->reason, $basis]),
        ], ['__aggregate_type' => 'transcript_calculation'])->withPlayhead($state['version'] + 1);
        $this->history->append($this->stream(), $context->correlation, $state['version'], $context, [$event]);
    }

    public function assertOperation(EntityId $operation, HistoryReadBudget $budget): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
        $budget->checkTime();
    }
}
