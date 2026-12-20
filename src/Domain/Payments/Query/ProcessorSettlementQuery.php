<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One recorded processor settlement. */
final readonly class ProcessorSettlementQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
