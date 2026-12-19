<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinition;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\Shared\ValueObject\EntityId;

/** Saves a course group draft at the expected revision. */
final readonly class SaveCourseGroupCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $revision,
        public CourseGroupDefinition|CourseGroupDefinitionV2 $definition,
    ) {
    }
}
