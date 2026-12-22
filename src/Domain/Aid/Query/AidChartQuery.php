<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Lists liability accounts for a currency. */
final readonly class AidChartQuery implements Query
{
    public function __construct(
        public string $currency,
        public ?EntityId $after,
    ) {
    }
}
