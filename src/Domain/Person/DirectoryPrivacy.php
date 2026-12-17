<?php

declare(strict_types=1);

namespace Domain\Person;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Person\Event\DirectoryPrivacyWasChosen;
use Domain\Person\Event\DirectoryPrivacyRequestWasRecorded;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\ValueObject\EntityId;

/** Actual student elections; default profile settings and generic holds are separate facts. */
final class DirectoryPrivacy extends EventSourcedAggregate implements \JsonSerializable
{
    public const array FIELDS = ['person_id', 'student_id', 'owner_user_id', 'operation_id',
        'previous_operation_id', 'identity_version', 'action', 'legacy_revision', 'intent'];
    public const array RECEIVED_FIELDS = ['owner_user_id', 'previous_operation_id', 'input', 'intent'];
    private ?StoredEvent $last = null;
    private ?StoredEvent $online = null;
    /** @var list<StoredEvent> Unvoided external decisions; every event remains in receipts/history. */
    private array $external = [];
    private array $receipts = [];
    private array $legacyHoldReviews = [];

    public static function validate(#[\SensitiveParameter] array $data): void
    {
        try {
            if (count($data) !== count(self::FIELDS) || array_diff(array_keys($data), self::FIELDS) !== []) {
                throw new CorruptHistoryException();
            }
            foreach (['person_id', 'student_id', 'owner_user_id', 'operation_id'] as $key) {
                if (!is_string($data[$key]) || new EntityId($data[$key])->value !== $data[$key]) {
                    throw new CorruptHistoryException();
                }
            }
            if ($data['previous_operation_id'] !== null) {
                if (
                    !is_string($data['previous_operation_id'])
                    || new EntityId($data['previous_operation_id'])->value !== $data['previous_operation_id']
                ) {
                    throw new CorruptHistoryException();
                }
            }
            if (
                !is_int($data['identity_version']) || $data['identity_version'] < 0
                || $data['identity_version'] > 2147483647
                || !in_array($data['action'], ['requested', 'rescinded'], true)
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['legacy_revision', 'intent'] as $key) {
                if (!is_string($data[$key]) || preg_match('/^[a-f0-9]{64}$/D', $data[$key]) !== 1) {
                    throw new CorruptHistoryException();
                }
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public static function reason(string $action): string
    {
        return match ($action) {
            'requested' => 'Student requested directory-information restriction.',
            'rescinded' => 'Student rescinded their recorded directory-information restriction.',
            default => throw new CorruptHistoryException(),
        };
    }

    public function permits(string $action, EntityId $owner): bool
    {
        $last = $this->online?->event->payload();
        $ownRequest = ($last['action'] ?? null) === 'requested' && $last['owner_user_id'] === $owner->value;
        return $action === 'requested' ? !$ownRequest : ($action === 'rescinded' && $ownRequest);
    }

    public function accept(StoredEvent $stored): void
    {
        $event = $stored->event;
        $context = $stored->context;
        if ($event instanceof DirectoryPrivacyRequestWasRecorded) {
            $this->acceptReceived($stored);
            return;
        }
        $data = $event->payload();
        self::validate($data);
        if (
            !$event instanceof DirectoryPrivacyWasChosen || !$event->aggregateId()->equals($this->aggregateId())
            || $data['person_id'] !== (string) $this->aggregateId() || $event->playhead() !== $this->playhead() + 1
            || $event->playhead() > 2000 || $context->origin !== 'command' || $context->actor === null
            || $context->actor->value !== $data['owner_user_id'] || $context->effectiveAt === null
            || $context->correlation?->value !== $data['operation_id']
            || $context->reason !== self::reason($data['action'])
            || $data['previous_operation_id'] !== $this->last?->context->correlation?->value
            || isset($this->receipts[$data['operation_id']]) || !$this->permits($data['action'], $context->actor)
        ) {
            throw new CorruptHistoryException();
        }
        $choice = new DirectoryPrivacyChoice(
            new EntityId($data['person_id']),
            new EntityId($data['student_id']),
            new EntityId($data['operation_id']),
            $data['identity_version'],
            $this->playhead(),
            $data['legacy_revision'],
            $data['action'],
            true
        );
        if (!hash_equals($data['intent'], $choice->intent($context->actor))) {
            throw new CorruptHistoryException();
        }
        $this->playhead = $event->playhead();
        $this->last = $stored;
        $this->online = $stored;
        $this->receipts[$data['operation_id']] = $stored;
    }

    public static function validateReceived(#[\SensitiveParameter] array $data): void
    {
        try {
            if (
                count($data) !== count(self::RECEIVED_FIELDS)
                || array_diff(array_keys($data), self::RECEIVED_FIELDS) !== []
                || !is_array($data['input'])
            ) {
                throw new CorruptHistoryException();
            }
            $command = ReceivedDirectoryPrivacyRequest::from($data['input']);
            $expected = $command->fields();
            $observed = $data['input'];
            ksort($expected);
            ksort($observed);
            if (
                $expected !== $observed || !is_string($data['owner_user_id'])
                || new EntityId($data['owner_user_id'])->value !== $data['owner_user_id']
                || !is_string($data['intent']) || preg_match('/^[a-f0-9]{64}$/D', $data['intent']) !== 1
            ) {
                throw new CorruptHistoryException();
            }
            if (
                $data['previous_operation_id'] !== null
                && (!is_string($data['previous_operation_id'])
                    || new EntityId($data['previous_operation_id'])->value !== $data['previous_operation_id'])
            ) {
                throw new CorruptHistoryException();
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function online(): ?StoredEvent
    {
        return $this->online;
    }

    public function reviewedLegacyHolds(): array
    {
        return $this->legacyHoldReviews;
    }

    public function external(): ?StoredEvent
    {
        return $this->external[count($this->external) - 1] ?? null;
    }

    public function restricted(): bool
    {
        return ($this->online?->event->payload()['action'] ?? null) === 'requested'
        || ($this->external()?->event->payload()['input']['action'] ?? null) === 'requested';
    }

    public function permitsReceived(ReceivedDirectoryPrivacyRequest $command): bool
    {
        $current = $this->external();
        $previous = $current?->event->payload()['input'];
        return match ($command->action) {
            'hold_voided' => $command->legacyRestriction !== null
            && $command->target?->value === ($this->legacyHoldReviews[$command->legacyRestriction->value]['operation'] ?? '')
            && $command->legacyRestrictionRevision
            === ($this->legacyHoldReviews[$command->legacyRestriction->value]['revision'] ?? null),
            'hold_verified' => $command->legacyRestriction !== null
            && $command->receivedOn >= ($this->legacyHoldReviews[$command->legacyRestriction->value]['received_on'] ?? ''),
            'voided' => $current !== null && $command->target?->value === $current->context->correlation?->value,
            'requested' => ($previous['action'] ?? null) !== 'requested'
            && ($previous === null || $command->receivedOn >= $previous['received_on']),
            'rescinded' => ($previous['action'] ?? null) === 'requested'
            && $command->receivedOn >= $previous['received_on'],
            default => false,
        };
    }

    private function acceptReceived(StoredEvent $stored): void
    {
        $event = $stored->event;
        $context = $stored->context;
        self::validateReceived($data = $event->payload());
        $command = ReceivedDirectoryPrivacyRequest::from($data['input']);
        if (
            !$event->aggregateId()->equals($this->aggregateId())
            || $command->person->value !== (string) $this->aggregateId()
            || $event->playhead() !== $this->playhead() + 1 || $event->playhead() > 2000
            || $command->version !== $this->playhead() || $context->origin !== 'command'
            || $context->actor === null || $context->effectiveAt === null
            || $context->correlation?->value !== $command->operation->value || $context->reason !== $command->reason
            || $data['previous_operation_id'] !== $this->last?->context->correlation?->value
            || isset($this->receipts[$command->operation->value]) || !$this->permitsReceived($command)
            || ($command->receivedOn !== null && $command->receivedOn > $context->effectiveAt->format('Y-m-d'))
            || !hash_equals($data['intent'], $command->intent($context->actor, new EntityId($data['owner_user_id'])))
        ) {
            throw new CorruptHistoryException();
        }
        if ($command->action === 'hold_verified') {
            $this->legacyHoldReviews[$command->legacyRestriction->value] = [
                'received_on' => $command->receivedOn,
                'operation' => $command->operation->value,
                'revision' => $command->legacyRestrictionRevision,
            ];
        } elseif ($command->action === 'hold_voided') {
            unset($this->legacyHoldReviews[$command->legacyRestriction->value]);
        } elseif ($command->action === 'voided') {
            array_pop($this->external);
        } else {
            $this->external[] = $stored;
        }
        $this->playhead = $event->playhead();
        $this->last = $stored;
        $this->receipts[$command->operation->value] = $stored;
    }

    public function last(): ?StoredEvent
    {
        return $this->last;
    }

    public function receipt(EntityId $operation): ?StoredEvent
    {
        return $this->receipts[$operation->value] ?? null;
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['directory_privacy' => '[protected]'];
    }
}
