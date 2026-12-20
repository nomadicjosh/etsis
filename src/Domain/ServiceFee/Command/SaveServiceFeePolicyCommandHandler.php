<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class SaveServiceFeePolicyCommandHandler implements CommandHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(SaveServiceFeePolicyCommand|Command $command): void
    {
        /** @var SaveServiceFeePolicyCommand $command */
        $this->service->savePolicy(
            $command->purpose,
            $command->version,
            $command->minor,
            $command->currency,
            $command->waivers,
        );
    }
}
