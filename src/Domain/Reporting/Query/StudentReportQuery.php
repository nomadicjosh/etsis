<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads one guided report. */
final readonly class StudentReportQuery implements Query
{
    public function __construct(
        public EntityId $report,
    ) {
    }
}
