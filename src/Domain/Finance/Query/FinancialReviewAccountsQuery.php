<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Accounts visible to a finance review (an audited read). */
final readonly class FinancialReviewAccountsQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $after = null,
    ) {
    }
}
