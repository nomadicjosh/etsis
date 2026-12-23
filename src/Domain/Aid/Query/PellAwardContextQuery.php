<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the Pell award editing context. */
final readonly class PellAwardContextQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
    ) {
    }
}
