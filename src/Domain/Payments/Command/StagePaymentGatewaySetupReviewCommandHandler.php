<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\GatewaySetup;

final readonly class StagePaymentGatewaySetupReviewCommandHandler implements CommandHandler
{
    public function __construct(
        private GatewaySetup $setup,
    ) {
    }

    public function handle(StagePaymentGatewaySetupReviewCommand|Command $command): void
    {
        /** @var StagePaymentGatewaySetupReviewCommand $c */
        $c = $command;
        $this->setup->review($c->kind, $c->input, $c->reason, $c->review);
    }
}
