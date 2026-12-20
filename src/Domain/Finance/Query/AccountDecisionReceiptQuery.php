<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\Enum\AccountEntryAction;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** An audited read of a confirmed account decision. */
final readonly class AccountDecisionReceiptQuery implements Query
{
    public function __construct(
        public AccountEntryAction $action,
        public AccountId $account,
        public ?EntityId $source,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
