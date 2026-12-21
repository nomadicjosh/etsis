<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The academic year a creation accepted, as the creation answers it; records nothing. */
final readonly class CreatedAcademicYearQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public int $startYear,
        public array $references,
        public string $revision,
    ) {
    }
}
