<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\Enum\AccountEntryAction;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed account entry decision. */
final readonly class ConfirmAccountEntryDecisionCommand implements Command
{
    public function __construct(
        public AccountEntryAction $action,
        public AccountId $account,
        public ?EntityId $source,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
