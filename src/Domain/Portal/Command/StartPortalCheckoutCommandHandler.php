<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\PortalPaymentService;

/** Staging is idempotent per payment id and keeps the original amount, method and receipt choices. */
final readonly class StartPortalCheckoutCommandHandler implements CommandHandler
{
    public function __construct(
        private PortalPaymentService $payments,
    ) {
    }

    public function handle(StartPortalCheckoutCommand|Command $command): void
    {
        /** @var StartPortalCheckoutCommand $command */
        $this->payments->checkout(
            $command->payment,
            $command->account,
            $command->amountMinor,
            $command->receipts,
            $command->collection,
        );
    }
}
