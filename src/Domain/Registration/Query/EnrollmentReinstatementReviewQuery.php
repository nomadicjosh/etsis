<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews reinstating a withdrawn attempt and seals the proof that confirming requires. */
final readonly class EnrollmentReinstatementReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
