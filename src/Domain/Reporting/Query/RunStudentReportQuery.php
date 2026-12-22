<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Runs a guided report page through the audited read. */
final readonly class RunStudentReportQuery implements Query
{
    public function __construct(
        public EntityId $report,
        public ?EntityId $after,
    ) {
    }
}
