<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's online meeting host links. */
final readonly class OnlineMeetingHostsQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
