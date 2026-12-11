<?php

declare(strict_types=1);

namespace Domain\AcademicRecord;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\AcademicRecord\Event\GradeChangePolicyWasPublished;
use Domain\AcademicRecord\Repository\GradeChangeRepository;
use Domain\AcademicRecord\ValueObject\GradeChangePolicyId;
use Domain\AcademicRecord\ValueObject\GradeChangeSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

final class GradeChangePolicy extends EventSourcedAggregate
{
    public const array FIELDS = ['operation_id', 'previous', 'policy'];

    private ?array $policy = null;

    public static function stream(): StreamReference
    {
        return new StreamReference(new GradeChangePolicyId(GradeChangeRepository::POLICY_ID), 'grade_change_policy');
    }

    public static function validate(array $payload): void
    {
        new EntityId($payload['operation_id']);
        GradeChangeSchema::policy($payload['previous']);
        GradeChangeSchema::policy($payload['policy']);
        if ($payload['policy']['revision'] !== $payload['previous']['revision'] + 1) {
            throw new CorruptHistoryException();
        }
    }

    public static function restore(
        HistoricalEventStore $history,
        HistoryReadBudget $budget,
        ?\Closure $observe = null,
    ): self {
        $stream = self::stream();
        $root = self::root($stream->aggregateId);
        $cursor = null;
        do {
            $page = $budget->page($history, $stream, $cursor);
            foreach ($page->events as $stored) {
                $root->accept($stored);
                $observe?->__invoke($stored);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($root->playhead() !== $page->throughVersion) {
            throw new CorruptHistoryException();
        }
        return $root;
    }

    private function accept(StoredEvent $stored): void
    {
        $event = $stored->event;
        if (
            !$event instanceof GradeChangePolicyWasPublished ||
            !$event->aggregateId()->equals($this->aggregateId()) ||
            $event->playhead() !== $this->playhead() + 1 ||
            $stored->context->origin !== 'command' ||
            $stored->context->actor === null || $stored->context->effectiveAt === null ||
            $stored->operation?->value !== $event->payload()['operation_id'] ||
            $stored->context->correlation?->value !== $event->payload()['operation_id']
        ) {
            throw new CorruptHistoryException();
        }
        $this->applyThat($event);
        $this->playhead = $event->playhead();
    }

    public function whenGradeChangePolicyWasPublished(GradeChangePolicyWasPublished $event): void
    {
        $payload = $event->payload();
        self::validate($payload);
        if ($this->policy !== null && $this->policy != $payload['previous']) {
            throw new CorruptHistoryException();
        }
        $this->policy = $payload['policy'];
    }

    public function policy(): ?array
    {
        return $this->policy;
    }
}
