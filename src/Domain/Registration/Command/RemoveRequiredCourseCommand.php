<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Remove a prerequisite course. */
final readonly class RemoveRequiredCourseCommand implements Command
{
    public function __construct(
        public EntityId $course,
        public EntityId $required,
    ) {
    }
}
