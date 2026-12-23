<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The connection one save operation recorded, without credentials. */
final readonly class SavedOnlineMeetingConnectionQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
