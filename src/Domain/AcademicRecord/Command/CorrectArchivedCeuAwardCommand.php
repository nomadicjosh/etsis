<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed correction to an archived CEU award. */
final readonly class CorrectArchivedCeuAwardCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $award,
        public EntityId $operation,
        public int $version,
        public int $earnedMilli,
        public string $completedOn,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
