<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of recorded processor settlements. */
final readonly class ProcessorSettlementDirectoryQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
    ) {
    }
}
