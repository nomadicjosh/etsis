<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of this staff member's working processor statements. */
final readonly class ProcessorStatementsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
