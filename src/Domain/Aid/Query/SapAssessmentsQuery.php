<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of SAP policies, schedules or a student’s assessments. */
final readonly class SapAssessmentsQuery implements Query
{
    public function __construct(
        public ?EntityId $student,
        public ?EntityId $after,
        public string $mode = 'staff',
    ) {
    }
}
