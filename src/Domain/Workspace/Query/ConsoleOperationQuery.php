<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in operator's console operation receipts. */
final readonly class ConsoleOperationQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
