<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Registration\ValueObject\RegistrationPlanSelection;

/** Review the signed-in student's own schedule plan. */
final readonly class OwnRegistrationPlanReviewQuery implements Query
{
    public function __construct(
        public RegistrationPlanSelection $selection,
    ) {
    }
}
