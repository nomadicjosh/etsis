<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in operator's reviewed console operations, newest first. */
final readonly class OperationsConsoleListingQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
