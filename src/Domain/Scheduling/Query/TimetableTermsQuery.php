<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Terms with the signed-in student's published timetable. */
final readonly class TimetableTermsQuery implements Query
{
    public function __construct(
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
