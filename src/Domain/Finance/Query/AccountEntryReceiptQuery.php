<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** An audited read of a staff-recorded payment or refund receipt. */
final readonly class AccountEntryReceiptQuery implements Query
{
    public function __construct(
        public AccountId $account,
        public EntityId $operation,
    ) {
    }
}
