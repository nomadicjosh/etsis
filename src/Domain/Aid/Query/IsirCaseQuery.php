<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One ISIR application’s verification and conflict casework. */
final readonly class IsirCaseQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
