<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** The accounting book and its periods for a currency. */
final readonly class AccountingOverviewQuery implements Query
{
    public function __construct(
        public string $currency,
        public ?string $after = null,
    ) {
    }
}
