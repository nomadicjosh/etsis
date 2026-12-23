<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Lists the asset accounts available for a Pell cash payment. */
final readonly class PellCashAssetsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after,
    ) {
    }
}
