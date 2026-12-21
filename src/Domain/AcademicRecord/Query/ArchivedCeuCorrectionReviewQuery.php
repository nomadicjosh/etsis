<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a proof for an archived CEU correction; records nothing. */
final readonly class ArchivedCeuCorrectionReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $award,
        public int $version,
        public int $earnedMilli,
        public string $completedOn,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
