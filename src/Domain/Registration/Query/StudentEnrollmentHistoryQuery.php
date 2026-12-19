<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student's enrollment history, optionally for one attempt. */
final readonly class StudentEnrollmentHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after = null,
        public ?EntityId $enrollment = null,
    ) {
    }
}
