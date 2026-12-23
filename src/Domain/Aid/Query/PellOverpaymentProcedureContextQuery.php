<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the Pell overpayment procedure context. */
final readonly class PellOverpaymentProcedureContextQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
    ) {
    }
}
