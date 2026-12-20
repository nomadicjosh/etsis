<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Ledger accounts that may receive a settlement. */
final readonly class ProcessorSettlementAccountsQuery implements Query
{
    public function __construct(
        public string $currency,
        public string $kind,
        public ?EntityId $after = null,
    ) {
    }
}
