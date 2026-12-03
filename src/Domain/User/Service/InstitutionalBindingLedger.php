<?php

declare(strict_types=1);

namespace Domain\User\Service;

use DateTimeImmutable;
use Domain\Shared\EventSourcing\{HistoricalEventStore, HistoryReadBudget, StreamReference, EventContext,
CorruptHistoryException, StoredEvent};
use Domain\Shared\ValueObject\{DerivedIdentity, EntityId};
use Domain\User\{InstitutionalIdentityBindings, InstitutionalIdentityClaim};
use Domain\User\Event\{InstitutionalIdentityWasBound, InstitutionalSubjectWasClaimed,
InstitutionalSubjectOwnershipWasCorrected};
use Domain\User\ValueObject\{InstitutionalBindingsId, InstitutionalSubjectClaimId, InstitutionalSubject};

/** Internal: entry points authorize, hold shared access/person locks and own the atomic transaction. */
final readonly class InstitutionalBindingLedger
{
    public function __construct(private HistoricalEventStore $history)
    {
    }

    public function load(EntityId $person, HistoryReadBudget $budget): InstitutionalIdentityBindings
    {
        $root = InstitutionalIdentityBindings::root(new InstitutionalBindingsId($person->value));
        $stream = new StreamReference($root->aggregateId(), 'institutional_identity_bindings');
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                $root->accept($stored);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return $root;
    }

    /** A correction cannot conceal a matching live old binding or invent its paired removal. */
    private function verifyCorrections(InstitutionalIdentityClaim $root, HistoryReadBudget $budget): void
    {
        $sources = [];
        foreach ($root->corrections() as $stored) {
            $data = $stored->event->payload();
            foreach (['source' => 'previous_person_id', 'target' => 'person_id'] as $prefix => $field) {
                $person = $data[$field];
                $sources[$person] ??= $this->load(new EntityId($person), $budget);
                $head = $sources[$person]->headAt($data[$prefix . '_bindings']['version']);
                $owner = $data[$prefix === 'source' ? 'previous_owner_user_id' : 'owner_user_id'];
                if (
                    !InstitutionalIdentityClaim::matchesReference($data[$prefix . '_bindings'], $head)
                    || ($sources[$person]->owner() !== null && $sources[$person]->owner() !== $owner)
                ) {
                    throw new CorruptHistoryException();
                }
            }
            $target = $sources[$data['person_id']]->currentAt(
                $data['identity']['provider'],
                $data['target_bindings']['version']
            );
            if (
                $target !== null
                && $this->subject($target) === new InstitutionalSubject(...$data['identity'])->fields()
            ) {
                throw new CorruptHistoryException();
            }
            $source = $sources[$data['previous_person_id']];
            $before = $source->currentAt($data['identity']['provider'], $data['source_bindings']['version']);
            $matching = $before !== null && $this->subject($before)
            === new InstitutionalSubject(...$data['identity'])->fields();
            if (!$matching) {
                if ($data['unlink'] !== null) {
                    throw new CorruptHistoryException();
                }
            } else {
                $operation = DerivedIdentity::from(
                    new EntityId($data['operation_id']),
                    'institutional-ownership-unlink'
                );
                $unlinked = $source->receipt($operation);
                $payload = $unlinked?->event->payload();
                if (
                    $data['unlink'] === null || $unlinked === null
                    || !InstitutionalIdentityClaim::matchesReference($data['unlink'], $unlinked)
                    || $unlinked->event->playhead() !== $data['source_bindings']['version'] + 1
                    || $payload['action'] !== 'unlinked'
                    || $payload['person_id'] !== $data['previous_person_id']
                    || $payload['owner_user_id'] !== $data['previous_owner_user_id']
                    || $payload['reference'] !== $before->event->payload()['reference']
                    || $payload['evidence_reference'] !== $data['evidence_reference']
                    || $payload['reason'] !== $data['reason']
                    || $payload['review_revision'] !== $data['review_revision']
                    || $unlinked->context->actor?->value !== $stored->context->actor?->value
                    || $unlinked->context->causation?->value !== $data['operation_id']
                ) {
                    throw new CorruptHistoryException();
                }
            }
            $budget->checkTime();
        }
    }

    private function subject(StoredEvent $stored): array
    {
        $reference = $stored->event->payload()['reference'];
        return new InstitutionalSubject($reference['provider'], $reference['issuer'], $reference['subject'])->fields();
    }

    public function correctOwnership(
        InstitutionalIdentityClaim $root,
        #[\SensitiveParameter] array $payload,
        EntityId $actor,
        DateTimeImmutable $on,
    ): void {
        $operation = new EntityId($payload['operation_id']);
        $event = InstitutionalSubjectOwnershipWasCorrected::occur(
            $root->aggregateId(),
            $payload,
            ['__aggregate_type' => 'institutional_identity_claim'],
        )->withPlayhead($root->playhead() + 1);
        $this->history->append(
            new StreamReference($root->aggregateId(), 'institutional_identity_claim'),
            $operation,
            $root->playhead(),
            new EventContext(
                $actor,
                $on,
                $operation,
                new EntityId($payload['previous_claim']['operation_id']),
                $payload['reason']
            ),
            [$event],
        );
    }

    public function claim(InstitutionalSubject $subject, HistoryReadBudget $budget): InstitutionalIdentityClaim
    {
        $root = InstitutionalIdentityClaim::root(new InstitutionalSubjectClaimId($subject->claimId()->value));
        $stream = new StreamReference($root->aggregateId(), 'institutional_identity_claim');
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                $root->accept($stored);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $this->verifyCorrections($root, $budget);
        return $root;
    }

    public function reserve(
        InstitutionalSubject $subject,
        EntityId $person,
        EntityId $owner,
        EntityId $operation,
        EntityId $actor,
        DateTimeImmutable $on,
        string $reason
    ): void {
        $claimOperation = DerivedIdentity::from($operation, 'institutional-subject-claim');
        $id = new InstitutionalSubjectClaimId($subject->claimId()->value);
        $event = InstitutionalSubjectWasClaimed::occur(
            $id,
            ['person_id' => $person->value,
            'owner_user_id' => $owner->value, 'identity' => $subject->fields(),
            'operation_id' => $claimOperation->value, 'binding_operation_id' => $operation->value],
            ['__aggregate_type' => 'institutional_identity_claim']
        )->withPlayhead(1);
        $this->history->append(
            new StreamReference($id, 'institutional_identity_claim'),
            $claimOperation,
            0,
            new EventContext($actor, $on, $claimOperation, reason: $reason),
            [$event]
        );
    }

    public function record(
        InstitutionalIdentityBindings $root,
        array $payload,
        EntityId $actor,
        DateTimeImmutable $on,
        ?EntityId $causation = null,
    ): void {
        $operation = new EntityId($payload['operation_id']);
        $event = InstitutionalIdentityWasBound::occur(
            $root->aggregateId(),
            $payload,
            ['__aggregate_type' => 'institutional_identity_bindings']
        )->withPlayhead($root->playhead() + 1);
        $this->history->append(
            new StreamReference($root->aggregateId(), 'institutional_identity_bindings'),
            $operation,
            $root->playhead(),
            new EventContext($actor, $on, $operation, $causation, reason: $payload['reason']),
            [$event]
        );
    }
}
