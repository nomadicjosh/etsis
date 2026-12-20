<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The refund outcome of the signed-in owner's withdrawal. */
final readonly class OwnerWithdrawalRefundQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
