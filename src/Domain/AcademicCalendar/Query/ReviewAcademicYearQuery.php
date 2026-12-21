<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;

/** Reviews the terms an academic year would generate. */
final readonly class ReviewAcademicYearQuery implements Query
{
    public function __construct(
        public int $startYear,
    ) {
    }
}
