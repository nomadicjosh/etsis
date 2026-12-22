<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a report request receipt. */
final readonly class ReportRequestReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
    ) {
    }
}
