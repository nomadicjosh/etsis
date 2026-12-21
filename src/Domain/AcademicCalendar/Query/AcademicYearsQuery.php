<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of academic years. */
final readonly class AcademicYearsQuery implements Query
{
    public function __construct(
        public ?EntityId $after,
        public string $search,
    ) {
    }
}
