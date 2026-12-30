<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One student's unverified imported rows with totals and a GPA estimate. */
final readonly class ImportedCourseHistoryStudentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $job = null,
    ) {
    }
}
