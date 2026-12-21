<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Find a student's removed-attempt correction receipt by operation; an audited read. */
final readonly class RemovedAttemptCorrectionLookupQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $operation,
    ) {
    }
}
