<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back a cancelled export; records nothing. */
final readonly class CancelledReportExportQuery implements Query
{
    public function __construct(
        public EntityId $report,
        public EntityId $export,
    ) {
    }
}
