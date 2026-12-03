<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

use Domain\Shared\ValueObject\EntityId;

/** Protected original acceptance references; no provider subject, email, token or credential copy. */
final readonly class InstitutionalSessionContext implements \JsonSerializable
{
    public function __construct(
        public string $provider,
        public EntityId $user,
        public EntityId $person,
        public EntityId $bindingEvent,
        public EntityId $trust,
        public EntityId $bindingsHead,
        #[\SensitiveParameter] public string $bindingsHeadHash,
        #[\SensitiveParameter] public string $revision,
    ) {
        if (!in_array($provider, ['google', 'microsoft'], true)) {
            throw new \InvalidArgumentException('A supported institutional session is required.');
        }
        foreach ([$bindingsHeadHash, $revision] as $hash) {
            if (preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
                throw new \InvalidArgumentException('A protected institutional session reference is required.');
            }
        }
    }

    public static function of(InstitutionalBoundAccount $bound): self
    {
        return new self(
            $bound->provider,
            $bound->account->user,
            $bound->account->person,
            $bound->bindingEvent,
            $bound->trust,
            $bound->bindingsHead,
            $bound->bindingsHeadHash,
            $bound->revision
        );
    }

    /** Internal authenticated storage only; never return from an ordinary response. */
    public function fields(): array
    {
        return ['provider' => $this->provider, 'user' => $this->user->value, 'person' => $this->person->value,
            'bindingEvent' => $this->bindingEvent->value, 'trust' => $this->trust->value,
            'bindingsHead' => $this->bindingsHead->value, 'bindingsHeadHash' => $this->bindingsHeadHash,
            'revision' => $this->revision];
    }

    public static function restore(#[\SensitiveParameter] array $fields): self
    {
        $keys = array_keys($fields);
        sort($keys);
        if (
            $keys !== [
            'bindingEvent', 'bindingsHead', 'bindingsHeadHash', 'person', 'provider', 'revision', 'trust', 'user',
            ]
        ) {
            throw new \InvalidArgumentException('A complete institutional session context is required.');
        }
        foreach (['user', 'person', 'bindingEvent', 'trust', 'bindingsHead'] as $key) {
            $fields[$key] = new EntityId($fields[$key]);
        }
        return new self(...$fields);
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_session_context' => '[protected]'];
    }
}
