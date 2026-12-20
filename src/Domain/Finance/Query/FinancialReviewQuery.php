<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One finance review (an audited read). */
final readonly class FinancialReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
