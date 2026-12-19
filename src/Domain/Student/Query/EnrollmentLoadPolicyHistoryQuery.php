<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The published history of a program's or the default enrollment load policy. */
final readonly class EnrollmentLoadPolicyHistoryQuery implements Query
{
    public function __construct(
        public ?EntityId $program,
        public ?string $cursor = null,
    ) {
    }
}
