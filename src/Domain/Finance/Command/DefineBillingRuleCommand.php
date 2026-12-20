<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\Enum\BillingBasis;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

/** Define a fee billing rule; the operation is its identifier and a repeat keeps the original. */
final readonly class DefineBillingRuleCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public EntityId $term,
        public ?EntityId $program,
        public string $name,
        public string $kind,
        public Money $amount,
        #[\SensitiveParameter] public string $reason,
        public BillingBasis $basis,
    ) {
    }
}
