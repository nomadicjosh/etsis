<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The exact current outcome of one of the signed-in owner's enrollments, never the restricted drop history. */
final readonly class EnrollmentOutcomeQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $enrollment,
    ) {
    }
}
