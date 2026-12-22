<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads one report request. */
final readonly class ReportRequestQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
