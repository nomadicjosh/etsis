<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The application this staff member entered under the identifier. */
final readonly class EnteredAdmissionApplicationQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $person,
        public EntityId $program,
        public EntityId $entryTerm,
    ) {
    }
}
