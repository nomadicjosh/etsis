<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One booking category. */
final readonly class BookingCategoryQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
