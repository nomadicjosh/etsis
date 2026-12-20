<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of tuition bills for staff or the signed-in owner. */
final readonly class TuitionBillsQuery implements Query
{
    public function __construct(
        public bool $pending,
        public string $mode,
        public ?EntityId $after = null,
    ) {
    }
}
