<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Lists eligibility review choices. */
final readonly class EligibilityChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public string $kind,
        public int $year,
        public ?EntityId $after,
    ) {
    }
}
