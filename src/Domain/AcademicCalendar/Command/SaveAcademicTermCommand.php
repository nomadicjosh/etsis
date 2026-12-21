<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Command;

use Codefy\CommandBus\Command;
use Domain\AcademicCalendar\ValueObject\AcademicTerm;
use Domain\Shared\ValueObject\EntityId;

/** Save an academic term against the revision staff reviewed. */
final readonly class SaveAcademicTermCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $academicYear,
        public AcademicTerm $term,
        public ?string $revision,
    ) {
    }
}
