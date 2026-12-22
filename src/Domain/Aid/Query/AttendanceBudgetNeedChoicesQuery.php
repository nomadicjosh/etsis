<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Lists need-review choices for an account. */
final readonly class AttendanceBudgetNeedChoicesQuery implements Query
{
    public function __construct(
        public EntityId $account,
        public string $kind,
        public int $year,
        public ?EntityId $after,
    ) {
    }
}
