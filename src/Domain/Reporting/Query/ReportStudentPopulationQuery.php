<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Reporting\Enum\StudentPopulationAction;
use Domain\Shared\ValueObject\EntityId;

/** Pages a report's students for a follow-up action through the audited read. */
final readonly class ReportStudentPopulationQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $offset,
        public StudentPopulationAction $action,
    ) {
    }
}
