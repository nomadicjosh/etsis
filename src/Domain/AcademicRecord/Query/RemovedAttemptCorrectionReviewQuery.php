<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review proof for correcting a removed attempt's registered credits. */
final readonly class RemovedAttemptCorrectionReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public int $version,
        public int $milli,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
