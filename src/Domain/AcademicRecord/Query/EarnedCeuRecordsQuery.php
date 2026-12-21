<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student's earned CEU records, one page at a time. */
final readonly class EarnedCeuRecordsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $after = null,
        public bool $removed = false,
        public ?EntityId $enrollment = null,
    ) {
    }
}
