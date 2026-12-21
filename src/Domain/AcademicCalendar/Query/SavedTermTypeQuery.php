<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Domain\AcademicCalendar\ValueObject\TermType;

/** The term type a save accepted, as the save answers it; records nothing. */
final readonly class SavedTermTypeQuery implements Query
{
    public function __construct(
        public TermType $type,
        public int $version,
    ) {
    }
}
