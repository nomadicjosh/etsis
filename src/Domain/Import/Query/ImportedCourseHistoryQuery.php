<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of imported course history rows by state, optionally of one job or student. */
final readonly class ImportedCourseHistoryQuery implements Query
{
    public function __construct(
        public string $state,
        public ?EntityId $job = null,
        public ?EntityId $student = null,
        public ?EntityId $after = null,
    ) {
    }
}
