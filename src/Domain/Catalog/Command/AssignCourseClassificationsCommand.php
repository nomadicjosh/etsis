<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assign a course's three classifications against its reviewed revision. */
final readonly class AssignCourseClassificationsCommand implements Command
{
    public function __construct(
        public EntityId $course,
        public ?EntityId $department,
        public ?EntityId $academicLevel,
        public ?EntityId $courseLevel,
        public string $revision,
    ) {
    }
}
