<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One fee for staff. */
final readonly class ServiceFeeQuery implements Query
{
    public function __construct(
        public EntityId $fee,
    ) {
    }
}
