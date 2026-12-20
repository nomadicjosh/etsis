<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\BillingRuleId;

/** Whether a billing rule a retirement names is already retired; it records nothing. */
final readonly class BillingRuleRetiredQuery implements Query
{
    public function __construct(
        public BillingRuleId $rule,
    ) {
    }
}
