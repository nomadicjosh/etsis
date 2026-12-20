<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** Whether the account already holds an operation a staff posting names; it records nothing. */
final readonly class AccountEntryRecordedQuery implements Query
{
    public function __construct(
        public AccountId $account,
        public EntityId $operation,
    ) {
    }
}
