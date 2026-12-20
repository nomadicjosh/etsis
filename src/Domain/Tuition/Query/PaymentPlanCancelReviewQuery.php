<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a reviewed plan cancellation; nothing is recorded. */
final readonly class PaymentPlanCancelReviewQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
