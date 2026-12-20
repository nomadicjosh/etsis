<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An audited page of payment plan templates. */
final readonly class PaymentPlanTemplatesQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
