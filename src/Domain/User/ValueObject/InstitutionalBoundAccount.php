<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

use Domain\Shared\ValueObject\EntityId;

/** Internal short-lived authority snapshot, not a cookie, provider proof or issued SIS session. */
final readonly class InstitutionalBoundAccount implements \JsonSerializable
{
    public function __construct(
        public InstitutionalAccount $account,
        public string $provider,
        public EntityId $bindingEvent,
        public EntityId $trust,
        public EntityId $bindingsHead,
        #[\SensitiveParameter] public string $bindingsHeadHash,
        #[\SensitiveParameter] public string $revision,
    ) {
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }
    public function __debugInfo(): array
    {
        return ['institutional_bound_account' => '[protected]'];
    }
}
