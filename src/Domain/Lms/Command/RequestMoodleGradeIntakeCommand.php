<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Queue a background intake of final Moodle grades for a section. */
final readonly class RequestMoodleGradeIntakeCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public EntityId $request,
        public int $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
