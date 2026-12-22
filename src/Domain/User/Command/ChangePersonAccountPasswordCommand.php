<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Sets a person's password; the password is never read back. */
final readonly class ChangePersonAccountPasswordCommand implements Command
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $password,
        public int $version,
        #[\SensitiveParameter] public ?string $current = null,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['password' => '[redacted]', 'current' => '[redacted]']);
    }
}
