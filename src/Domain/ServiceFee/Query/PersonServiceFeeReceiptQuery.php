<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of a fee operation found by person. */
final readonly class PersonServiceFeeReceiptQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public EntityId $operation,
    ) {
    }
}
