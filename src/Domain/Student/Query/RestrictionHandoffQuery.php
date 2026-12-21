<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A recorded hold handoff, read with an audit entry. */
final readonly class RestrictionHandoffQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public bool $compare,
    ) {
    }
}
