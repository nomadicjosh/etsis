<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Shared\ValueObject\EntityId;

/** Post one staff-recorded entry; a repeated operation keeps its original posting. */
final readonly class PostAccountEntryCommand implements Command
{
    public function __construct(
        public AccountId $account,
        public EntityId $operation,
        public EntryType $type,
        public Money $amount,
        public int $position,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public PaymentDetails $details,
    ) {
    }
}
