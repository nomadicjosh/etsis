<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** End an employee position. */
final readonly class EndEmployeePositionCommand implements Command
{
    public function __construct(
        public EntityId $employee,
        public EntityId $id,
        public int $version,
        public ?string $through,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
