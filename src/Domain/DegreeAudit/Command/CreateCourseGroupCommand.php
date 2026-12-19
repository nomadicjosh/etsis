<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinition;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\Shared\ValueObject\EntityId;

/** Creates a course group draft under the caller's id. */
final readonly class CreateCourseGroupCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public CourseGroupDefinition|CourseGroupDefinitionV2 $definition,
    ) {
    }
}
