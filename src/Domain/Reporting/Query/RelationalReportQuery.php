<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads one saved report. */
final readonly class RelationalReportQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
