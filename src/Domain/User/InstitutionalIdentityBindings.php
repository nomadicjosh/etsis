<?php

declare(strict_types=1);

namespace Domain\User;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Shared\EventSourcing\{CorruptHistoryException, StoredEvent};
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Event\InstitutionalIdentityWasBound;
use Domain\User\ValueObject\InstitutionalSubject;

/** Actual attributed identity-link decisions; no account, permission, credential or person is inferred. */
final class InstitutionalIdentityBindings extends EventSourcedAggregate implements \JsonSerializable
{
    public const array FIELDS = ['person_id', 'owner_user_id', 'operation_id', 'previous_operation_id',
        'action', 'provider', 'reference', 'evidence_reference', 'verified_identity', 'reason',
        'intent', 'review_revision', 'requested_version'];
    private ?StoredEvent $last = null;
    private array $current = [];
    private array $receipts = [];
    private ?string $owner = null;

    public static function validate(#[\SensitiveParameter] array $data): void
    {
        try {
            $keys = array_keys($data);
            sort($keys);
            $expected = self::FIELDS;
            sort($expected);
            if (
                $keys !== $expected || !in_array($data['action'], ['linked', 'unlinked'], true)
                || !in_array($data['provider'], ['google', 'microsoft'], true) || $data['verified_identity'] !== true
                || !is_array($data['reference'])
                || count($data['reference']) !== 5
                || array_diff(
                    array_keys($data['reference']),
                    ['provider', 'issuer', 'subject', 'trust_id', 'email']
                ) !== []
                || $data['reference']['provider'] !== $data['provider']
                || !is_string($data['intent']) || preg_match('/^[a-f0-9]{64}$/D', $data['intent']) !== 1
                || !is_string($data['review_revision'])
                || preg_match('/^[a-f0-9]{64}$/D', $data['review_revision']) !== 1
                || !is_int($data['requested_version']) || $data['requested_version'] < 0
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['person_id', 'owner_user_id', 'operation_id'] as $key) {
                new EntityId($data[$key]);
            }
            if ($data['previous_operation_id'] !== null) {
                new EntityId($data['previous_operation_id']);
            }
            new EntityId($data['reference']['trust_id']);
            new InstitutionalSubject(
                $data['reference']['provider'],
                $data['reference']['issuer'],
                $data['reference']['subject']
            );
            if (
                !is_string($data['reference']['email']) || strlen($data['reference']['email']) > 191
                || strtolower($data['reference']['email']) !== $data['reference']['email']
                || filter_var($data['reference']['email'], FILTER_VALIDATE_EMAIL) === false
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['reason' => 500, 'evidence_reference' => 255] as $key => $maximum) {
                if (
                    !is_string($data[$key]) || $data[$key] !== trim($data[$key]) || $data[$key] === ''
                    || !mb_check_encoding($data[$key], 'UTF-8') || mb_strlen($data[$key]) > $maximum
                    || preg_match('/[\x00-\x1f\x7f]/u', $data[$key])
                ) {
                    throw new CorruptHistoryException();
                }
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function accept(StoredEvent $stored): void
    {
        $event = $stored->event;
        $data = $event->payload();
        self::validate($data);
        $before = $this->current[$data['provider']] ?? null;
        if (
            !$event instanceof InstitutionalIdentityWasBound || !$event->aggregateId()->equals($this->aggregateId())
            || $data['person_id'] !== (string) $this->aggregateId() || $event->playhead() !== $this->playhead() + 1
            || $event->playhead() > 2000 || $data['requested_version'] !== $event->playhead() - 1
            || ($this->last !== null && $stored->context->effectiveAt < $this->last->context->effectiveAt)
            || $stored->context->origin !== 'command'
            || $stored->context->actor === null || $stored->context->effectiveAt === null
            || $stored->context->correlation?->value !== $data['operation_id']
            || $stored->context->reason !== $data['reason'] || isset($this->receipts[$data['operation_id']])
            || ($this->owner !== null && $this->owner !== $data['owner_user_id'])
            || $data['previous_operation_id'] !== $this->last?->context->correlation?->value
            || ($data['action'] === 'linked' && $before !== null)
            || ($data['action'] === 'unlinked'
                && ($before === null || $before->event->payload()['reference'] !== $data['reference']))
        ) {
            throw new CorruptHistoryException();
        }
        $input = ['provider' => $data['provider'], 'action' => $data['action'],
            'subject' => $data['action'] === 'linked' ? $data['reference']['subject'] : null,
            'provider_email' => $data['action'] === 'linked' ? $data['reference']['email'] : null,
            'evidence_reference' => $data['evidence_reference'], 'verified_identity' => true];
        $intent = hash('sha256', json_encode([$stored->context->actor->value, $data['person_id'],
            $data['requested_version'], $input, $data['reason']], JSON_THROW_ON_ERROR));
        if (!hash_equals($data['intent'], $intent)) {
            throw new CorruptHistoryException();
        }
        $this->playhead = $event->playhead();
        $this->last = $stored;
        $this->owner = $data['owner_user_id'];
        $this->current[$data['provider']] = $data['action'] === 'linked' ? $stored : null;
        $this->receipts[$data['operation_id']] = $stored;
    }

    public function current(string $provider): ?StoredEvent
    {
        return $this->current[$provider] ?? null;
    }
    public function last(): ?StoredEvent
    {
        return $this->last;
    }
    /** Internal historical prefix inspection after complete verified replay; never an ordinary history response. */
    public function headAt(int $version): ?StoredEvent
    {
        if ($version < 0 || $version > $this->playhead()) {
            throw new CorruptHistoryException();
        }
        foreach ($this->receipts as $stored) {
            if ($stored->event->playhead() === $version) {
                return $stored;
            }
        }
        if ($version !== 0) {
            throw new CorruptHistoryException();
        }
        return null;
    }
    public function currentAt(string $provider, int $version): ?StoredEvent
    {
        $this->headAt($version);
        $result = null;
        foreach ($this->receipts as $stored) {
            if ($stored->event->playhead() > $version) {
                break;
            }
            $data = $stored->event->payload();
            if ($data['provider'] === $provider) {
                $result = $data['action'] === 'linked' ? $stored : null;
            }
        }
        return $result;
    }
    public function lastForProvider(string $provider): ?StoredEvent
    {
        $result = null;
        foreach ($this->receipts as $stored) {
            if ($stored->event->payload()['provider'] === $provider) {
                $result = $stored;
            }
        }
        return $result;
    }
    public function owner(): ?string
    {
        return $this->owner;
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
        return ['institutional_identity_bindings' => '[protected]'];
    }
}
