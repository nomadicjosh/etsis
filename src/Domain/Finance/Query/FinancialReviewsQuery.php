<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of finance reviews. */
final readonly class FinancialReviewsQuery implements Query
{
    public function __construct(
        public ?string $status,
        public ?EntityId $after = null,
    ) {
    }
}
