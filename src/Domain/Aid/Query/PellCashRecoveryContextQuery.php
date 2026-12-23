<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the context for restoring or voiding a Pell cash check. */
final readonly class PellCashRecoveryContextQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $id,
        public string $kind,
    ) {
    }
}
