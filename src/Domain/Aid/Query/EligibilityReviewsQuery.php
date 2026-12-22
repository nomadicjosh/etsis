<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pages eligibility reviews for a student. */
final readonly class EligibilityReviewsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after,
        public string $mode,
    ) {
    }
}
