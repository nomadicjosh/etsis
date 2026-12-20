<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One account's general ledger detail (an audited read). */
final readonly class GeneralLedgerDetailQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
        public EntityId $account,
        public int $offset = 0,
    ) {
    }
}
