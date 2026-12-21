<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** The attendance mark that was recorded, in the shape recording returned. */
final readonly class RecordedAttendanceQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public DateTimeImmutable $heldOn,
        public string $status,
        public EntityId $enrollment,
    ) {
    }
}
