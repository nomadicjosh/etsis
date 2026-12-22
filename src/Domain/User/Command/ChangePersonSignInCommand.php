<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Enables or disables a person's sign-in, idempotent per operation. */
final readonly class ChangePersonSignInCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public bool $enabled,
        public int $version,
        public EntityId $operation,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['reason' => '[redacted]']);
    }
}
