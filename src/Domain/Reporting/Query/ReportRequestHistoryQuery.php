<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pages a report request's history. */
final readonly class ReportRequestHistoryQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $afterVersion,
    ) {
    }
}
