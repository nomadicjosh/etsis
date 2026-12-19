<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The owner’s financial outcome of an enrollment’s current closure. */
final readonly class ClosureChargeQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $enrollment,
    ) {
    }
}
