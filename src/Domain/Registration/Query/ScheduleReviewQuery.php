<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review how a section fits the student’s current schedule. */
final readonly class ScheduleReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
    ) {
    }
}
