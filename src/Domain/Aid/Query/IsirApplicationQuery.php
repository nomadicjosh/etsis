<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One ISIR application with its history. */
final readonly class IsirApplicationQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
