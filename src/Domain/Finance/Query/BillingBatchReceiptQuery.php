<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An audited read of a completed billing batch. */
final readonly class BillingBatchReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
