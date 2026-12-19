<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of one student's tax form requests, or the office queue when no student is given. */
final readonly class TaxFormRequestsQuery implements Query
{
    public function __construct(
        public ?EntityId $student,
        public ?EntityId $after = null,
    ) {
    }
}
