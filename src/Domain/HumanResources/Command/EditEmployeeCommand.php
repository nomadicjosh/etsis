<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Edit employment details. */
final readonly class EditEmployeeCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $jobTitle,
        public bool $active,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
