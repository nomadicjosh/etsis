<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a review of an expense journal; records nothing. */
final readonly class AccountingExpenseReviewQuery implements Query
{
    public function __construct(
        public string $currency,
        public int $amountMinor,
        public EntityId $asset,
        public string $reference,
        public string $postedOn,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
