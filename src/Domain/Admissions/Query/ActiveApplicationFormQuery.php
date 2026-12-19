<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The published form that applicants to a program complete. */
final readonly class ActiveApplicationFormQuery implements Query
{
    public function __construct(
        public EntityId $program,
    ) {
    }
}
