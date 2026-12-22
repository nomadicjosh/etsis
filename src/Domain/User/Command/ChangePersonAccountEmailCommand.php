<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Changes a person's sign-in email at an expected version. */
final readonly class ChangePersonAccountEmailCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public string $email,
        public int $version,
    ) {
    }
}
