<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A program's enrollment load policy, or the institution default when the program is null. */
final readonly class EnrollmentLoadPolicyQuery implements Query
{
    public function __construct(
        public ?EntityId $program,
    ) {
    }
}
