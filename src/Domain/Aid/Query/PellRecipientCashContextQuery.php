<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the context for paying Pell cash to a recipient. */
final readonly class PellRecipientCashContextQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public ?EntityId $source,
    ) {
    }
}
