<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\BillingRuleId;

/** A billing rule as staff see it. */
final readonly class BillingRuleQuery implements Query
{
    public function __construct(
        public BillingRuleId $rule,
    ) {
    }
}
