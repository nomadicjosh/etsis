<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Staff create a person, with a pending sign-in account, under a caller operation. */
final readonly class CreateStaffPersonCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public string $givenName,
        public string $familyName,
        #[\SensitiveParameter] public string $email,
        public ?string $institutionalId = null,
    ) {
    }
}
