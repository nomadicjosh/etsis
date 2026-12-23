<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Add employment for a person under a caller-chosen id. */
final readonly class AddEmployeeCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $person,
        public string $jobTitle,
    ) {
    }
}
