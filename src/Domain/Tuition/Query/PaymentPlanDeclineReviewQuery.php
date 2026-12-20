<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a reviewed request decline; nothing is recorded. */
final readonly class PaymentPlanDeclineReviewQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public EntityId $request,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
