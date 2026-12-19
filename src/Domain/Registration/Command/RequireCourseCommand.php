<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Make one course a prerequisite of another. */
final readonly class RequireCourseCommand implements Command
{
    public function __construct(
        public EntityId $course,
        public EntityId $required,
    ) {
    }
}
