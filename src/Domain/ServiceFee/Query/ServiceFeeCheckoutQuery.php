<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The hosted page of the owner's open fee checkout; reading it starts no provider session. */
final readonly class ServiceFeeCheckoutQuery implements Query
{
    public function __construct(
        public EntityId $fee,
    ) {
    }
}
