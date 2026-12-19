<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's published timetable for one term. */
final readonly class StudentTimetableQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public ?string $date = null,
        public string $view = 'week',
    ) {
    }
}
