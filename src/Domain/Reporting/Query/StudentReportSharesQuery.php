<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pages the colleagues a report is shared with. */
final readonly class StudentReportSharesQuery implements Query
{
    public function __construct(
        public EntityId $report,
        public ?EntityId $after,
    ) {
    }
}
