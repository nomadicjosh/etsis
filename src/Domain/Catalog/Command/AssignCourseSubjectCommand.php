<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assign or clear a course's subject against its reviewed revision. */
final readonly class AssignCourseSubjectCommand implements Command
{
    public function __construct(
        public EntityId $course,
        public ?EntityId $subject,
        public string $revision,
    ) {
    }
}
