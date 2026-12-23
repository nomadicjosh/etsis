<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a student's Pell recipient cash record for staff or the owner. */
final readonly class PellRecipientCashQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public string $mode,
    ) {
    }
}
