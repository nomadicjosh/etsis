<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An archived CEU award's corrections, one page at a time. */
final readonly class ArchivedCeuCorrectionHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $award,
        public ?string $cursor = null,
    ) {
    }
}
