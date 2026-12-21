<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Compare a removed attempt with a later attempt; an audited read. */
final readonly class RemovedAttemptComparisonQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $later,
        public bool $laterRemoved,
    ) {
    }
}
