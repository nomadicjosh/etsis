<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An application's current program, for correction. */
final readonly class AdmissionProgramQuery implements Query
{
    public function __construct(
        public EntityId $application,
    ) {
    }
}
