<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Domain\AcademicCalendar\ValueObject\AcademicTerm;
use Domain\Shared\ValueObject\EntityId;

/** The term a save accepted, as the save answers it; records nothing. */
final readonly class SavedAcademicTermQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $academicYear,
        public AcademicTerm $term,
        public ?string $revision,
    ) {
    }
}
