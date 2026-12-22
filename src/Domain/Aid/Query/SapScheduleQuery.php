<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A program’s SAP policy schedule. */
final readonly class SapScheduleQuery implements Query
{
    public function __construct(
        public EntityId $program,
    ) {
    }
}
