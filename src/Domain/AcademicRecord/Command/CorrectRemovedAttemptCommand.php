<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed correction of a removed attempt's registered credits. */
final readonly class CorrectRemovedAttemptCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $operation,
        public int $version,
        public int $milli,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $proof,
    ) {
    }
}
