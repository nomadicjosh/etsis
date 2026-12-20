<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One tuition bill for staff or the signed-in owner. */
final readonly class TuitionBillQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public string $mode,
        public ?EntityId $invoiceAfter = null,
    ) {
    }
}
