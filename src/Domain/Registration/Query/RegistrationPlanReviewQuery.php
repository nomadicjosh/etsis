<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Registration\ValueObject\RegistrationPlanSelection;

/** Review a schedule plan for one student and seal a proof. */
final readonly class RegistrationPlanReviewQuery implements Query
{
    public function __construct(
        public RegistrationPlanSelection $selection,
        public bool $byStaff,
    ) {
    }
}
