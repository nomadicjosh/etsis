<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Lists Pell posting counterparts. */
final readonly class PellPostingCounterpartsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after = null,
    ) {
    }
}
