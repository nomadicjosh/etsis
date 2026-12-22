<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a reviewed guided report page for export through the audited read. */
final readonly class StudentReportExportPageQuery implements Query
{
    public function __construct(
        public EntityId $report,
        public string $revision,
        public ?EntityId $after,
    ) {
    }
}
