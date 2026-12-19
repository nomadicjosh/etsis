<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The global grading scale, or a program's scale and inheritance. */
final readonly class GradingScaleQuery implements Query
{
    public function __construct(
        public ?EntityId $program = null,
    ) {
    }
}
