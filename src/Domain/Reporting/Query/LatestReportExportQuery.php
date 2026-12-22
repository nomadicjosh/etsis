<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the caller's latest export of a report. */
final readonly class LatestReportExportQuery implements Query
{
    public function __construct(
        public EntityId $report,
    ) {
    }
}
