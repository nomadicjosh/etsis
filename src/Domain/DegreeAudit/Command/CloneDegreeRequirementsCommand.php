<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Clones one published requirements version into a new, empty target draft with the given id. */
final readonly class CloneDegreeRequirementsCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $source,
        public EntityId $version,
        public EntityId $program,
        public EntityId $year,
        public ?EntityId $specialization = null,
    ) {
    }
}
