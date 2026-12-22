<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews delivering a report to a request. */
final readonly class ReviewReportDeliveryQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $report,
    ) {
    }
}
