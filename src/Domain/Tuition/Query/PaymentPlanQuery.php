<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A bill's payment plan, for staff or its owner. */
final readonly class PaymentPlanQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public string $mode = "staff",
    ) {
    }
}
