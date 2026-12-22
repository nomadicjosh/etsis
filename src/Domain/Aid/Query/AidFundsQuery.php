<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pages aid funds. */
final readonly class AidFundsQuery implements Query
{
    public function __construct(
        public ?EntityId $after,
    ) {
    }
}
