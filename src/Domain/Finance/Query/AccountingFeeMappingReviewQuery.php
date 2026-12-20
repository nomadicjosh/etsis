<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** Seals a review of the service-fee account mapping; records nothing. */
final readonly class AccountingFeeMappingReviewQuery implements Query
{
    public function __construct(
        public string $currency,
        public array $mapping,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
