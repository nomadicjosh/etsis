<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A recorded return from hiatus, read with an audit entry. */
final readonly class HiatusReturnQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $hiatus,
        public EntityId $operation,
    ) {
    }
}
