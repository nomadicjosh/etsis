<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of awards made from a transfer equivalency. */
final readonly class TransferEquivalencyAwardsQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $after = null,
    ) {
    }
}
