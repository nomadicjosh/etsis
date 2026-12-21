<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review proof for resolving a grade-change request. */
final readonly class GradeChangeReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $outcome,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
