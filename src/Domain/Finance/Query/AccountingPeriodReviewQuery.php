<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** Seals a review of a new accounting period; records nothing. */
final readonly class AccountingPeriodReviewQuery implements Query
{
    public function __construct(
        public string $currency,
        public string $label,
        public string $startsOn,
        public string $endsOn,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
