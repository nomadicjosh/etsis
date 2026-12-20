<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One refund case for staff or the signed-in owner. */
final readonly class RefundCaseQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $mode,
    ) {
    }
}
