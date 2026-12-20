<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;

/** Equate an external course with an institutional course. */
final readonly class EquateTransferCourseCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $institution,
        public EntityId $externalCourse,
        public EntityId $course,
        public DateRange $dates,
        public int $minimumGradeRank,
        public int $creditsMilli,
        public string $awardedGrade,
    ) {
    }
}
