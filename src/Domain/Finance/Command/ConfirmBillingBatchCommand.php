<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;

/** Confirm a reviewed term billing batch. */
final readonly class ConfirmBillingBatchCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
