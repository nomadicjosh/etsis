<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class PrepareServiceFeeCommandHandler implements CommandHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(PrepareServiceFeeCommand|Command $command): void
    {
        /** @var PrepareServiceFeeCommand $command */
        $this->service->prepare($command->person, $command->purpose, $command->target, "staff");
    }
}
