<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back the export a request accepted; records nothing. */
final readonly class RequestedReportExportQuery implements Query
{
    public function __construct(
        public EntityId $report,
        public EntityId $operation,
        public int $version,
    ) {
    }
}
