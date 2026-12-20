<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded receipt of a tuition bill operation. */
final readonly class TuitionBillReceiptQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public EntityId $operation,
        public bool $compare = false,
    ) {
    }
}
