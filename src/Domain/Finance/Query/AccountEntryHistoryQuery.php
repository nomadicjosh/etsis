<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** An audited page of one account entry history. */
final readonly class AccountEntryHistoryQuery implements Query
{
    public function __construct(
        public AccountId $account,
        public EntityId $operation,
        public int $after,
        public ?int $throughPosition,
    ) {
    }
}
