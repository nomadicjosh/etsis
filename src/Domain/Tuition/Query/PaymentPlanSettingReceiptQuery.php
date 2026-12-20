<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of a recorded template or assignment. */
final readonly class PaymentPlanSettingReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
        public ?EntityId $schedule = null,
    ) {
    }
}
