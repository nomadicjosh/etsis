<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Cancel a section's queued or running grade intake. */
final readonly class CancelMoodleGradeIntakeCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public int $revision,
    ) {
    }
}
