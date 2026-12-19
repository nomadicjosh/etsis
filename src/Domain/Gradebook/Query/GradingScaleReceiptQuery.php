<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of this staff member's recorded grading-scale change. */
final readonly class GradingScaleReceiptQuery implements Query
{
    public function __construct(
        public ?EntityId $program,
        public EntityId $operation,
    ) {
    }
}
