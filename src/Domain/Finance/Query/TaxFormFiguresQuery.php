<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a year's 1098-T figures. */
final readonly class TaxFormFiguresQuery implements Query
{
    public function __construct(
        public int $year,
        public ?EntityId $after = null,
    ) {
    }
}
