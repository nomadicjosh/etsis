<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A calendar file of the published timetable revision the student reviewed. */
final readonly class TimetableCalendarQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public string $revision,
        public ?string $date = null,
        public string $view = 'week',
    ) {
    }
}
