<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** Review revised opening totals. */
final readonly class ReviewOpeningTotalsQuery implements Query
{
    public function __construct(
        public string $currency,
        public string $expectedDebits,
        public string $expectedCredits,
        public string $reference,
        public bool $sourceReviewed,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
