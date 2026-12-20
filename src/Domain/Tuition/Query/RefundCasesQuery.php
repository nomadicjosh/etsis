<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of refund cases for staff or the signed-in owner. */
final readonly class RefundCasesQuery implements Query
{
    public function __construct(
        public string $mode,
        public ?EntityId $after = null,
        public ?EntityId $bill = null,
    ) {
    }
}
