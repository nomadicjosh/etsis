<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Record a student's attendance mark for one class date. */
final readonly class RecordAttendanceCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public DateTimeImmutable $heldOn,
        public string $status,
        public ?string $revision,
        public EntityId $enrollment,
    ) {
    }
}
