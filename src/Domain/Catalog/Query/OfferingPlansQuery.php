<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of recorded offering plans. */
final readonly class OfferingPlansQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
