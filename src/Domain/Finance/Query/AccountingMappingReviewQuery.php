<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a review of the accounting mapping; records nothing. */
final readonly class AccountingMappingReviewQuery implements Query
{
    public function __construct(
        public string $currency,
        public string $timezone,
        public string $receivableCode,
        public string $receivableTitle,
        public EntityId $charge,
        public EntityId $payment,
        public EntityId $refund,
        public array $sources,
        public array $methods,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
