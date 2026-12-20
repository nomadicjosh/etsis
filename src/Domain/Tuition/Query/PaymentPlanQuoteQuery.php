<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A proposed installment schedule for a bill. */
final readonly class PaymentPlanQuoteQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public string $selection,
        public ?EntityId $template,
    ) {
    }
}
