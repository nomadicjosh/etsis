<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Catalog\ValueObject\OfferingPlan;
use Domain\Shared\ValueObject\EntityId;

/** Create a term's draft sections under the operation the caller chose. */
final readonly class SaveOfferingPlanCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public OfferingPlan $plan,
        public string $revision,
    ) {
    }
}
