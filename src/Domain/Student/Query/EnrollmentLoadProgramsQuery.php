<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Programs whose enrollment load policy can be reviewed. */
final readonly class EnrollmentLoadProgramsQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
