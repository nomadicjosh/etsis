<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's enrollment verification letter for one term; issuing it is audited. */
final readonly class EnrollmentVerificationQuery implements Query
{
    public function __construct(public EntityId $student, public EntityId $term)
    {
    }
}
