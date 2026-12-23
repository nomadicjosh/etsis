<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of primary position history. */
final readonly class PrimaryPositionHistoryQuery implements Query
{
    public function __construct(
        public EntityId $employee,
        public int $after,
        public ?int $through,
    ) {
    }
}
