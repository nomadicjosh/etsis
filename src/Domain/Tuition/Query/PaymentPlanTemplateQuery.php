<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One payment plan template. */
final readonly class PaymentPlanTemplateQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
