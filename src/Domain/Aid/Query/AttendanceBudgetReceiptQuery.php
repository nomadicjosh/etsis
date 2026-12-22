<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads an audited attendance budget receipt. */
final readonly class AttendanceBudgetReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $account,
        public EntityId $operation,
    ) {
    }
}
