<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the context for a Pell COD return. */
final readonly class PellReturnCodContextQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $payment,
        public EntityId $return,
    ) {
    }
}
