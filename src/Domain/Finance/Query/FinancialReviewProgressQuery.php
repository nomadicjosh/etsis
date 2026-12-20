<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Registrar-visible progress of a finance hand-off, or null when none exists. */
final readonly class FinancialReviewProgressQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $hiatus,
    ) {
    }
}
