<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Existing journals a settlement may be associated with. */
final readonly class ProcessorSettlementJournalsQuery implements Query
{
    public function __construct(
        public string $currency,
        public ?EntityId $after = null,
    ) {
    }
}
