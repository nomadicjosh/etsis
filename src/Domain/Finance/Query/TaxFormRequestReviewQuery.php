<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An open tax form request for staff review. */
final readonly class TaxFormRequestReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
