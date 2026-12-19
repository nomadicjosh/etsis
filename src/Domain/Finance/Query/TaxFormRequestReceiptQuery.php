<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A tax form request the owner made, or an outcome staff recorded; the office channel has no student. */
final readonly class TaxFormRequestReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?EntityId $student,
    ) {
    }
}
