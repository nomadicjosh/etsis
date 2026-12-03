<?php

declare(strict_types=1);

namespace Domain\User;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Shared\EventSourcing\{CorruptHistoryException, StoredEvent};
use Domain\Shared\ValueObject\{DerivedIdentity, EntityId};
use Domain\User\Event\InstitutionalSubjectWasClaimed;
use Domain\User\Event\InstitutionalSubjectOwnershipWasCorrected;
use Domain\User\ValueObject\InstitutionalSubject;
use Domain\User\ValueObject\InstitutionalOwnershipCorrection;

/** Original reservations survive unlinking. Only a separate attributed correction changes the current reservation. */
final class InstitutionalIdentityClaim extends EventSourcedAggregate implements \JsonSerializable
{
    public const array FIELDS = ['person_id', 'owner_user_id', 'identity', 'operation_id', 'binding_operation_id'];
    private ?StoredEvent $claim = null;
    private array $receipts = [];
    private array $corrections = [];

    public static function validate(#[\SensitiveParameter] array $data): void
    {
        try {
            $keys = array_keys($data);
            sort($keys);
            $expected = self::FIELDS;
            sort($expected);
            if (
                $keys !== $expected || !is_array($data['identity'])
                || count($data['identity']) !== 3
                || array_diff(array_keys($data['identity']), ['provider', 'issuer', 'subject']) !== []
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['person_id', 'owner_user_id', 'operation_id', 'binding_operation_id'] as $key) {
                new EntityId($data[$key]);
            }
            new InstitutionalSubject(...$data['identity']);
            if (
                DerivedIdentity::from(
                    new EntityId($data['binding_operation_id']),
                    'institutional-subject-claim'
                )->value !== $data['operation_id']
            ) {
                throw new CorruptHistoryException();
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function accept(StoredEvent $stored): void
    {
        $event = $stored->event;
        $data = $event->payload();
        if ($event instanceof InstitutionalSubjectWasClaimed) {
            self::validate($data);
            if ($this->claim !== null || $event->playhead() !== 1) {
                throw new CorruptHistoryException();
            }
        } elseif ($event instanceof InstitutionalSubjectOwnershipWasCorrected) {
            InstitutionalOwnershipCorrection::validate($data);
            $previous = $this->claim;
            if (
                $previous === null || $event->playhead() !== $this->playhead() + 1
                || $event->playhead() > 2000
                || !self::matchesReference($data['previous_claim'], $previous)
                || $data['previous_person_id'] !== $previous->event->payload()['person_id']
                || $data['previous_owner_user_id'] !== $previous->event->payload()['owner_user_id']
                || new InstitutionalSubject(...$data['identity'])->fields()
                    !== new InstitutionalSubject(...$previous->event->payload()['identity'])->fields()
                || $stored->context->causation?->value !== $previous->context->correlation?->value
                || $stored->context->effectiveAt < $previous->context->effectiveAt
                || $stored->context->reason !== $data['reason']
                || $stored->context->actor === null
                || $data['intent'] !== InstitutionalOwnershipCorrection::intent(
                    $stored->context->actor,
                    new EntityId($data['previous_person_id']),
                    InstitutionalOwnershipCorrection::request($data),
                    $data['reason'],
                )
            ) {
                throw new CorruptHistoryException();
            }
        } else {
            throw new CorruptHistoryException();
        }
        $subject = new InstitutionalSubject(...$data['identity']);
        if (
            !$event->aggregateId()->equals($this->aggregateId()) || isset($this->receipts[$data['operation_id']])
            || (string) $event->aggregateId() !== $subject->claimId()->value
            || $stored->context->origin !== 'command' || $stored->context->actor === null
            || $stored->context->effectiveAt === null || $stored->context->reason === null
            || $stored->context->correlation?->value !== $data['operation_id']
        ) {
            throw new CorruptHistoryException();
        }
        $this->claim = $stored;
        $this->playhead = $event->playhead();
        $this->receipts[$data['operation_id']] = $stored;
        if ($event instanceof InstitutionalSubjectOwnershipWasCorrected) {
            $this->corrections[] = $stored;
        }
    }

    public function claim(): ?StoredEvent
    {
        return $this->claim;
    }
    public function receipt(EntityId $operation): ?StoredEvent
    {
        return $this->receipts[$operation->value] ?? null;
    }
    public function corrections(): array
    {
        return $this->corrections;
    }
    public static function reference(?StoredEvent $stored): array
    {
        return ['event_id' => $stored?->id->value, 'hash' => $stored?->hash,
            'operation_id' => $stored?->context->correlation?->value,
            'version' => $stored?->event->playhead() ?? 0];
    }
    public static function matchesReference(array $reference, ?StoredEvent $stored): bool
    {
        ksort($reference);
        return $reference === self::reference($stored);
    }
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }
    public function __debugInfo(): array
    {
        return ['institutional_identity_claim' => '[protected]'];
    }
}
