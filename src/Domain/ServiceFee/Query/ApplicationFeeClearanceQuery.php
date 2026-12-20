<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The original application fee clearance for the open staff intake. */
final readonly class ApplicationFeeClearanceQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public EntityId $fee,
        public EntityId $program,
        public EntityId $term,
    ) {
    }
}
