<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of processor connections available for settlement. */
final readonly class ProcessorConnectionsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
