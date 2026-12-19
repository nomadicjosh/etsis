<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;

/** A person found by institutional ID, for person managers. */
final readonly class PersonByInstitutionalIdQuery implements Query
{
    public function __construct(
        public string $institutionalId,
    ) {
    }
}
