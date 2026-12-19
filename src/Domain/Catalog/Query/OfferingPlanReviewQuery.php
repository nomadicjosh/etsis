<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Catalog\ValueObject\OfferingPlan;

/** Check a plan of draft sections for a term; nothing is recorded. */
final readonly class OfferingPlanReviewQuery implements Query
{
    public function __construct(
        public OfferingPlan $plan,
    ) {
    }
}
