<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\AccountId;

/** One statement for an account the signed-in member owns. */
final readonly class OwnAccountStatementQuery implements Query
{
    public function __construct(
        public AccountId $account,
    ) {
    }
}
