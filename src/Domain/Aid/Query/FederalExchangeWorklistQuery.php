<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the audited federal exchange worklist. */
final readonly class FederalExchangeWorklistQuery implements Query
{
    public function __construct(
        public ?int $year,
        public string $filter,
        public ?EntityId $after,
    ) {
    }
}
