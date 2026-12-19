<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\PortalPaymentService;

final readonly class ResumePortalCheckoutCommandHandler implements CommandHandler
{
    public function __construct(
        private PortalPaymentService $payments,
    ) {
    }

    public function handle(ResumePortalCheckoutCommand|Command $command): void
    {
        /** @var ResumePortalCheckoutCommand $command */
        $this->payments->resume($command->account);
    }
}
