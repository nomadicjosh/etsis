<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a ready export through the audited download. */
final readonly class ReportExportDownloadQuery implements Query
{
    public function __construct(
        public EntityId $report,
        public EntityId $export,
    ) {
    }
}
