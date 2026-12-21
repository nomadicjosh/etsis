<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a student's score on an assignment. */
final readonly class RecordScoreCommand implements Command
{
    public function __construct(
        public EntityId $assignment,
        public EntityId $student,
        public ?int $earnedHundredths,
        public int $version,
        public ?bool $excused,
        public string $assignmentRevision,
        public EntityId $enrollment,
    ) {
    }
}
