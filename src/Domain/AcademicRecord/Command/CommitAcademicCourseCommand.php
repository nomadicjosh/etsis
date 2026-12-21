<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed course publication decision. */
final readonly class CommitAcademicCourseCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
