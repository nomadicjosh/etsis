<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a student's Pell overpayment record. */
final readonly class PellOverpaymentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public string $mode,
        public ?int $version,
    ) {
    }
}
