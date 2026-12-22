<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of received ISIR applications. */
final readonly class IsirApplicationsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
