<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a final grade decision; it only seals a proof. */
final readonly class FinalGradeReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $grade,
        public int $version,
        public ?EntityId $assignment,
        #[\SensitiveParameter] public string $reason,
        public ?string $effectiveOn,
        public bool $gradeEvidence,
        public ?string $courseworkRevision,
        public EntityId $enrollment,
        public bool $initialOnly,
        public bool $reconcileQuantities,
        public ?int $attemptedMilli,
    ) {
    }
}
