<?php

declare(strict_types=1);

namespace Domain\Person\Service;

use DateTimeImmutable;
use Domain\Person\DirectoryPrivacy;
use Domain\Person\Event\DirectoryPrivacyWasChosen;
use Domain\Person\Event\DirectoryPrivacyRequestWasRecorded;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Person\ValueObject\DirectoryPrivacyId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

/** Internal port; calling services authorize, lock the person and own the transaction. */
final readonly class DirectoryPrivacyLedger
{
    public function __construct(private HistoricalEventStore $history)
    {
    }

    public function load(EntityId $person, HistoryReadBudget $budget): DirectoryPrivacy
    {
        $root = DirectoryPrivacy::root(new DirectoryPrivacyId($person->value));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($person), $cursor);
            foreach ($page->events as $stored) {
                $root->accept($stored);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return $root;
    }

    public function record(
        DirectoryPrivacy $before,
        DirectoryPrivacyChoice $choice,
        EntityId $actor,
        DateTimeImmutable $on,
    ): void {
        $event = DirectoryPrivacyWasChosen::occur($before->aggregateId(), [
            'person_id' => $choice->person->value, 'student_id' => $choice->student->value,
            'owner_user_id' => $actor->value, 'operation_id' => $choice->operation->value,
            'previous_operation_id' => $before->last()?->context->correlation?->value,
            'identity_version' => $choice->identityVersion, 'action' => $choice->action,
            'legacy_revision' => $choice->legacyRevision, 'intent' => $choice->intent($actor),
        ], ['__aggregate_type' => 'directory_privacy'])->withPlayhead($before->playhead() + 1);
        $this->history->append(
            $this->stream($choice->person),
            $choice->operation,
            $choice->version,
            new EventContext($actor, $on, $choice->operation, reason: DirectoryPrivacy::reason($choice->action)),
            [$event]
        );
    }

    public static function reference(DirectoryPrivacy $root): array
    {
        return [$root->playhead(), $root->last()?->id->value, $root->last()?->hash];
    }

    public function recordReceived(
        DirectoryPrivacy $before,
        ReceivedDirectoryPrivacyRequest $command,
        EntityId $actor,
        EntityId $owner,
        DateTimeImmutable $on,
    ): void {
        $event = DirectoryPrivacyRequestWasRecorded::occur($before->aggregateId(), [
            'owner_user_id' => $owner->value,
            'previous_operation_id' => $before->last()?->context->correlation?->value,
            'input' => $command->fields(), 'intent' => $command->intent($actor, $owner),
        ], ['__aggregate_type' => 'directory_privacy'])->withPlayhead($before->playhead() + 1);
        $this->history->append(
            $this->stream($command->person),
            $command->operation,
            $command->version,
            new EventContext($actor, $on, $command->operation, reason: $command->reason),
            [$event]
        );
    }

    public function verifyOperation(EntityId $operation): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
    }

    public static function receivedReceipt(StoredEvent $stored): array
    {
        $input = $stored->event->payload()['input'];
        return ['person_id' => $input['person_id'], 'student_id' => $input['student_id'],
            'operation_id' => $input['operation_id'], 'version' => $stored->event->playhead(),
            'action' => $input['action'], 'effective_at' => $stored->context->effectiveAt?->format(DATE_ATOM),
            ...array_intersect_key($input, ['legacy_restriction_id' => true])];
    }

    public static function receipt(StoredEvent $stored): array
    {
        $data = $stored->event->payload();
        return ['person_id' => $data['person_id'], 'student_id' => $data['student_id'],
            'operation_id' => $data['operation_id'], 'version' => $stored->event->playhead(),
            'action' => $data['action'], 'effective_at' => $stored->context->effectiveAt?->format(DATE_ATOM)];
    }

    private function stream(EntityId $person): StreamReference
    {
        return new StreamReference(new DirectoryPrivacyId($person->value), 'directory_privacy');
    }
}
