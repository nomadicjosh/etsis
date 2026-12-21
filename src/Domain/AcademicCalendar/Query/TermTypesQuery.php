<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of term types. */
final readonly class TermTypesQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
