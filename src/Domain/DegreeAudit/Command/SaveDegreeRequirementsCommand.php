<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\Shared\ValueObject\EntityId;

/** Saves a degree requirements draft at the expected revision. */
final readonly class SaveDegreeRequirementsCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $revision,
        public AuditRequirementsV3 $definition,
    ) {
    }
}
