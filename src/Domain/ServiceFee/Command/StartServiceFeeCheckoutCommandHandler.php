<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\ServiceFee\Service\ServiceFeeCheckout;

final readonly class StartServiceFeeCheckoutCommandHandler implements CommandHandler
{
    public function __construct(
        private ServiceFeeCheckout $service,
    ) {
    }

    public function handle(StartServiceFeeCheckoutCommand|Command $command): void
    {
        /** @var StartServiceFeeCheckoutCommand $command */
        $this->service->checkout($command->fee, $command->collection, $command->policyRevision);
    }
}
