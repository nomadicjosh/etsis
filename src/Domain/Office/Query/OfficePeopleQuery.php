<?php

declare(strict_types=1);

namespace Domain\Office\Query;

use Codefy\QueryBus\Query;

/** People who may be named on an office. */
final readonly class OfficePeopleQuery implements Query
{
    public function __construct(
        public string $search,
        public bool $accountsOnly = false,
    ) {
    }
}
