<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Domain\AcademicCalendar\ValueObject\TermType;

/** The terms a term type would generate from a start year. */
final readonly class PreviewTermTypeQuery implements Query
{
    public function __construct(
        public TermType $type,
        public int $startYear,
    ) {
    }
}
