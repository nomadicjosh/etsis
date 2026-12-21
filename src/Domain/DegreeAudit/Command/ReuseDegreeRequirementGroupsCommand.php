<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Moves a draft's embedded groups into independent course group library drafts. */
final readonly class ReuseDegreeRequirementGroupsCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $revision,
    ) {
    }
}
