<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pages terms for attendance budgets. */
final readonly class AttendanceBudgetTermsQuery implements Query
{
    public function __construct(
        public ?EntityId $after,
    ) {
    }
}
