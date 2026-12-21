<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Opens the working draft for a program year, creating it under the given id when none exists. */
final readonly class OpenDegreeRequirementsCommand implements Command
{
    public function __construct(
        public EntityId $program,
        public EntityId $year,
        public EntityId $id,
        public ?EntityId $specialization = null,
    ) {
    }
}
