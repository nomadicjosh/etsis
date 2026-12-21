<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Whether a class is ready for grade certification. */
final readonly class GradeCertificationReadinessQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
