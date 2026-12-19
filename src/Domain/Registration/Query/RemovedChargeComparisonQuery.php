<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Compare the charge outcomes of two removed enrollments. */
final readonly class RemovedChargeComparisonQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $enrollment,
        public EntityId $later,
    ) {
    }
}
