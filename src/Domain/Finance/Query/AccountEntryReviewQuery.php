<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\Enum\AccountEntryAction;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Finance\ValueObject\RefundAllocation;
use Domain\Shared\ValueObject\EntityId;

/** Review an account entry decision; it seals a proof and records only the review audit. */
final readonly class AccountEntryReviewQuery implements Query
{
    public function __construct(
        public AccountEntryAction $action,
        public AccountId $account,
        public ?EntityId $source,
        public int $position,
        #[\SensitiveParameter] public string $reason,
        public ?EntryType $type = null,
        public ?Money $amount = null,
        #[\SensitiveParameter] public ?PaymentDetails $details = null,
        public ?RefundAllocation $allocation = null,
    ) {
    }
}
