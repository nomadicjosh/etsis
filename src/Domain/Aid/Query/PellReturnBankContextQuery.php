<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the context for a Pell bank return. */
final readonly class PellReturnBankContextQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $payment,
        public EntityId $return,
        public string $kind,
        public ?EntityId $attempt,
    ) {
    }
}
