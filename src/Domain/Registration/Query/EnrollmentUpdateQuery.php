<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's course-registration notifications. */
final readonly class EnrollmentUpdateQuery implements Query
{
    public function __construct(public EntityId $notice)
    {
    }
}
