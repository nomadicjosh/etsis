<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the context for a new eligibility review. */
final readonly class EligibilityContextQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $pursuit,
        public EntityId $period,
        public EntityId $source,
    ) {
    }
}
