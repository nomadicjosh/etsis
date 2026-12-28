<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A printable student copy of one 1098-T. */
final readonly class TaxFormCopyQuery implements Query
{
    public function __construct(
        public int $year,
        public EntityId $student,
    ) {
    }
}
