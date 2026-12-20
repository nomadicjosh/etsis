<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in owner's fee with its payment status. */
final readonly class OwnServiceFeeStatusQuery implements Query
{
    public function __construct(
        public EntityId $fee,
    ) {
    }
}
