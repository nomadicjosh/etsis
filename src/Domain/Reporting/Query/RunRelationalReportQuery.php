<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Runs a saved report page through the audited read. */
final readonly class RunRelationalReportQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $offset,
    ) {
    }
}
