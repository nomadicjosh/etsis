<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** Opening position conversion status. */
final readonly class OpeningPositionOverviewQuery implements Query
{
    public function __construct(
        public string $currency,
    ) {
    }
}
