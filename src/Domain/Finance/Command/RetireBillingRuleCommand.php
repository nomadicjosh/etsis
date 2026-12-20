<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\ValueObject\BillingRuleId;

/** Retire a billing rule; a repeated retirement keeps the original. */
final readonly class RetireBillingRuleCommand implements Command
{
    public function __construct(
        public BillingRuleId $rule,
        public int $position,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
