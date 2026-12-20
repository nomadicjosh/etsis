<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** Whether an account entry a staff reversal names is already reversed; it records nothing. */
final readonly class AccountEntryReversedQuery implements Query
{
    public function __construct(
        public AccountId $account,
        public EntityId $operation,
    ) {
    }
}
