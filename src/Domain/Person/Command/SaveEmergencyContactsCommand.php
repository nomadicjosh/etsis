<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Replace a person's emergency contacts as the owner or as authorized staff. */
final readonly class SaveEmergencyContactsCommand implements Command
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public array $contacts,
        public int $version,
        public bool $staff = false,
    ) {
    }
}
