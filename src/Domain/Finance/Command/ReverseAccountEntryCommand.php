<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** Reverse one student account entry; a repeated reversal keeps the original. */
final readonly class ReverseAccountEntryCommand implements Command
{
    public function __construct(
        public AccountId $account,
        public EntityId $operation,
        public int $position,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
