<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Registration\ValueObject\RegistrationBatchSelection;

/** Review a registration of one or more students in a section and seal a proof. */
final readonly class RegistrationReviewQuery implements Query
{
    public function __construct(
        public RegistrationBatchSelection $selection,
        public bool $byStaff = true,
    ) {
    }
}
