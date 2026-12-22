<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pages attendance budgets. */
final readonly class AttendanceBudgetsQuery implements Query
{
    public function __construct(
        public ?EntityId $account,
        public ?EntityId $after,
        public string $mode,
        public bool $choices,
    ) {
    }
}
