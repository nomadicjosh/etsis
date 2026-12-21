<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's gradebook calculation setup. */
final readonly class GradebookCalculationSetupQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
