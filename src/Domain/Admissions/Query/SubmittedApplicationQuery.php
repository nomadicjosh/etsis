<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The application that the caller's own submission created. */
final readonly class SubmittedApplicationQuery implements Query
{
    public function __construct(
        public EntityId $submission,
        public EntityId $person,
    ) {
    }
}
