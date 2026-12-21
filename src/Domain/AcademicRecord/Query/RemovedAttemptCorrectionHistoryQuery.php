<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a removed attempt's correction history; an audited read. */
final readonly class RemovedAttemptCorrectionHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public ?string $cursor,
    ) {
    }
}
