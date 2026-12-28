<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One student's 1098-T figures with the postings behind them. */
final readonly class TaxFormStudentFiguresQuery implements Query
{
    public function __construct(
        public int $year,
        public EntityId $student,
    ) {
    }
}
