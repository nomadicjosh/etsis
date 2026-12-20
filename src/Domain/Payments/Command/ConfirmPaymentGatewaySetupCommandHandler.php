<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\GatewaySetup;

final readonly class ConfirmPaymentGatewaySetupCommandHandler implements CommandHandler
{
    public function __construct(
        private GatewaySetup $setup,
    ) {
    }

    public function handle(ConfirmPaymentGatewaySetupCommand|Command $command): void
    {
        /** @var ConfirmPaymentGatewaySetupCommand $c */
        $c = $command;
        $this->setup->confirm($c->review, $c->token);
    }
}
