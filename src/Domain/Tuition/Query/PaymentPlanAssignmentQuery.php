<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A tuition schedule's payment plan assignment. */
final readonly class PaymentPlanAssignmentQuery implements Query
{
    public function __construct(
        public EntityId $schedule,
    ) {
    }
}
