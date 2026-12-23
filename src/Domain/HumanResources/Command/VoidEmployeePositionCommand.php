<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Void or restore an employee position. */
final readonly class VoidEmployeePositionCommand implements Command
{
    public function __construct(
        public EntityId $employee,
        public EntityId $id,
        public int $version,
        public bool $voided,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
