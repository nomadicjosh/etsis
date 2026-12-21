<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Service;

use Domain\AcademicRecord\Event\AcademicWorkPursuitWasRecorded;
use Domain\AcademicRecord\Repository\WorkPursuitRepository;
use Domain\AcademicRecord\ValueObject\WorkPursuitId;
use Domain\AcademicRecord\WorkPursuit;
use Domain\AcademicRecord\WorkReuseGroup;
use Domain\AcademicRecord\Event\WorkReuseGroupWasRecorded;
use Domain\AcademicRecord\ValueObject\WorkReuseGroupId;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

/** Internal ledger; creators and reviewed office commands own authorization and the student lock. */
final readonly class WorkPursuitLedger
{
    public function __construct(
        private WorkPursuitRepository $records,
        private HistoricalEventStore $history,
        private UnitOfWork $transactions,
        private StudentAccess $access,
        private Clock $clock,
    ) {
    }

    public function load(
        EntityId $credit,
        ?HistoryReadBudget $budget = null,
        ?\Closure $observe = null,
    ): WorkPursuit {
        $budget ??= new HistoryReadBudget();
        $root = WorkPursuit::root(new WorkPursuitId($credit->value));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($credit), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                $observe?->__invoke($stored);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if (self::fingerprint($root->projection()) !== self::fingerprint($this->records->projection($credit))) {
            throw new CorruptHistoryException();
        }
        return $root;
    }

    /**
     * Internal curated page. The caller verifies current academic work and holds its student's lock.
     * @param array<string,string> $source
     * @return array{items:list<array<string,mixed>>,next_cursor:?string,through_version:int}
     */
    public function timeline(
        EntityId $credit,
        array $source,
        HistoryReadBudget $budget,
        ?string $cursor = null,
    ): array {
        $root = $this->load($credit, $budget);
        $projection = $root->projection();
        if ($projection !== null && self::fingerprint($projection['source']) !== self::fingerprint($source)) {
            throw new CorruptHistoryException();
        }
        // The store binds the continuation to this stream and freezes its original committed head.
        $page = $budget->page($this->history, $this->stream($credit), $cursor);
        if ($page->throughVersion > $root->playhead()) {
            throw new CorruptHistoryException();
        }
        $items = [];
        foreach ($page->events as $stored) {
            $event = $stored->event;
            if (!$event instanceof AcademicWorkPursuitWasRecorded) {
                throw new CorruptHistoryException();
            }
            $payload = $event->payload();
            $items[] = ['version' => $event->playhead(), 'action' => $payload['action'],
                'assignment_id' => $payload['assignment_id'],
                'effective_at' => $stored->context->effectiveAt?->format(DATE_ATOM),
                'recorded_at' => $stored->recordedAt->format(DATE_ATOM)];
        }
        return ['items' => $items, 'next_cursor' => $page->nextCursor,
            'through_version' => $page->throughVersion];
    }

    /** Internal creation only, after the genuine institutional/transfer award is projected.
     * @param array<string,mixed> $credit Canonical credit facts supplied by the actual creator.
     */
    public function attributeNew(array $credit, EntityId $assignment, EntityId $actor): void
    {
        $id = new EntityId($credit['id']);
        $operation = PublishedGradeId::forVersion($id, 'academic.work.pursuit');
        $this->record($id, [
            'decision_id' => $operation->value, 'previous_decision_id' => null, 'action' => 'attribute',
            'source' => self::source($credit), 'assignment_id' => $assignment->value,
            'academic_version' => 1, 'work_hash' => self::fingerprint($credit),
        ], 0, new EventContext(
            $actor,
            $this->clock->now(),
            $operation,
            reason: 'Pursuit attribution recorded with the accepted academic-work creation.'
        ));
    }

    /** @param array<string,mixed> $payload
     * @return array{
     *     receipt:array{operation_id:string,first_version:int,last_version:int,event_ids:list<string>},
     *     new:bool
     * }
     */
    public function record(
        EntityId $credit,
        array $payload,
        int $expectedVersion,
        EventContext $context,
        ?HistoryReadBudget $budget = null,
    ): array {
        return $this->transactions->run(function () use (
            $credit,
            $payload,
            $expectedVersion,
            $context,
            $budget
        ): array {
            if ($context->actor?->value !== $this->access->authenticatedUserId()->value) {
                throw new \Domain\Shared\Exception\AccessDeniedException('The academic-work actor changed.');
            }
            $root = $this->load($credit, $budget);
            $event = AcademicWorkPursuitWasRecorded::occur(
                new WorkPursuitId($credit->value),
                $payload,
                ['__aggregate_type' => 'work_pursuit']
            )->withPlayhead($expectedVersion + 1);
            $receipt = $this->history->append(
                $this->stream($credit),
                new EntityId($payload['decision_id']),
                $expectedVersion,
                $context,
                [$event]
            );
            $new = $receipt['event_ids'] === [(string) $event->eventId()];
            if ($new) {
                $root->acceptHistorical($event);
                $this->records->save($root, $expectedVersion);
            }
            return ['receipt' => $receipt, 'new' => $new];
        });
    }

    /** @param array<string,mixed> $credit
     * @return array{student_id:string,credit_id:string,origin:string,source_id:string}
     */
    public static function source(array $credit): array
    {
        return ['student_id' => $credit['student_id'], 'credit_id' => $credit['id'],
            'origin' => $credit['credit_type'], 'source_id' => $credit['source_id']];
    }

    public static function fingerprint(mixed $value): string
    {
        return hash('sha256', json_encode(self::ordered($value), JSON_THROW_ON_ERROR));
    }
    private static function ordered(mixed $value): mixed
    {
        if (is_array($value)) {
            if (!array_is_list($value)) {
                ksort($value, SORT_STRING);
            }
            $value = array_map(self::ordered(...), $value);
        }
        return $value;
    }
    /** Caller holds the student lock and the transaction containing all member approvals. */
    public function recordGroup(EntityId $operation, array $members, EventContext $context): void
    {
        if (
            $context->actor === null || $context->effectiveAt === null ||
            $context->correlation?->value !== $operation->value || trim($context->reason ?? '') === ''
        ) {
            throw new CorruptHistoryException();
        }
        WorkReuseGroup::validate($members);
        $stream = $this->groupStream($operation);
        $event = WorkReuseGroupWasRecorded::occur(
            $stream->aggregateId,
            $members,
            ['__aggregate_type' => WorkReuseGroup::TYPE],
        )->withPlayhead(1);
        $receipt = $this->history->append($stream, $operation, 0, $context, [$event]);
        if ($receipt['event_ids'] !== [(string) $event->eventId()]) {
            throw new CorruptHistoryException();
        }
    }

    private function groupStream(EntityId $operation): StreamReference
    {
        return new StreamReference(new WorkReuseGroupId($operation->value), WorkReuseGroup::TYPE);
    }

    public function group(EntityId $operation, EntityId $student, EntityId $actor): ?array
    {
        $stored = $this->history->latest($this->groupStream($operation));
        if ($stored === null || $stored->context->actor?->value !== $actor->value) {
            return null;
        }
        $payload = $stored->event->payload();
        if (
            !$stored->event instanceof WorkReuseGroupWasRecorded || $stored->event->playhead() !== 1 ||
            $stored->operation?->value !== $operation->value ||
            $stored->context->correlation?->value !== $operation->value ||
            $this->history->verifyOperation($operation) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        WorkReuseGroup::validate($payload);
        return $payload['student_id'] === $student->value ? $payload : null;
    }

    public function decision(
        EntityId $credit,
        EntityId $operation,
        EntityId $actor,
        EntityId $correlation,
        array $source,
        HistoryReadBudget $budget,
    ): ?array {
        // Creation records establish ownership without a staff review or a recoverable review reference.
        if ($operation->value === PublishedGradeId::forVersion($credit, 'academic.work.pursuit')->value) {
            return null;
        }
        $found = null;
        $observe = static function (StoredEvent $stored) use ($operation, $actor, $correlation, &$found): void {
            if (
                $stored->operation?->value !== $operation->value ||
                $stored->context->actor?->value !== $actor->value ||
                $stored->context->correlation?->value !== $correlation->value
            ) {
                return;
            }
            $payload = $stored->event->payload();
            if ($found !== null || $payload['decision_id'] !== $operation->value) {
                throw new CorruptHistoryException();
            }
            $found = [
                'action' => $payload['action'],
                'assignment_id' => $payload['assignment_id'],
                'version' => $stored->event->playhead(),
                'effective_at' => $stored->context->effectiveAt->format(DATE_ATOM),
                'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
            ];
        };
        $root = $this->load($credit, $budget, $observe);
        if ($found === null) {
            return null;
        }
        if (
            self::fingerprint($root->projection()['source']) !== self::fingerprint($source) ||
            $this->history->verifyOperation($operation) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        return $found + ['applies_now' => $root->appliesTo($found['assignment_id'])];
    }

    /**
     * The store receipt of one recorded decision, as its original append returned it. Reads only.
     * Caller authorizes and holds the student lock.
     *
     * @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>}
     */
    public function decisionReceipt(
        EntityId $credit,
        EntityId $operation,
        EntityId $actor,
        EntityId $correlation,
        #[\SensitiveParameter] string $reason,
        HistoryReadBudget $budget,
    ): array {
        $found = null;
        $observe = static function (StoredEvent $stored) use ($operation, &$found): void {
            if ($stored->operation?->value !== $operation->value) {
                return;
            }
            if ($found !== null) {
                throw new CorruptHistoryException();
            }
            $found = $stored;
        };
        $this->load($credit, $budget, $observe);
        if (
            $found === null || !$found->event instanceof AcademicWorkPursuitWasRecorded ||
            $found->event->payload()['decision_id'] !== $operation->value ||
            $found->context->actor?->value !== $actor->value ||
            $found->context->correlation?->value !== $correlation->value ||
            $found->context->reason !== $reason
        ) {
            throw new \Domain\Shared\Exception\RecordNotFoundException(
                \Codefy\Framework\Helpers\trans('This academic-work decision was not found.'),
            );
        }
        $this->verifyDecisionOperation($operation);
        $version = $found->event->playhead();
        return [
            'operation_id' => $operation->value,
            'first_version' => $version,
            'last_version' => $version,
            'event_ids' => [(string) $found->event->eventId()],
        ];
    }

    public function stream(EntityId $credit): StreamReference
    {
        return new StreamReference(new WorkPursuitId($credit->value), 'work_pursuit');
    }

    public function verifyDecisionOperation(EntityId $operation): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
    }
}
