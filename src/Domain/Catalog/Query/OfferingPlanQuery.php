<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One recorded offering plan and, once published, its publication. */
final readonly class OfferingPlanQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
