<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An application with its labels and submission, for admissions staff. */
final readonly class ApplicationReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
    ) {
    }
}
