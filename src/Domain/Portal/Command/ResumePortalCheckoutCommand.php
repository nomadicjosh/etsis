<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Reopen the owner's original pending checkout for an account. */
final readonly class ResumePortalCheckoutCommand implements Command
{
    public function __construct(
        public EntityId $account,
    ) {
    }
}
