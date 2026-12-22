<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Reporting\Enum\StudentPopulationAction;
use Domain\Shared\ValueObject\EntityId;

/** Verifies selected report students for a follow-up action through the audited read. */
final readonly class SelectReportStudentsQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public array $students,
        public int $version,
        public StudentPopulationAction $action,
    ) {
    }
}
