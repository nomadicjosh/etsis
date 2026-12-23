<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\PositionService;

final readonly class EndEmployeePositionCommandHandler implements CommandHandler
{
    public function __construct(
        private PositionService $service,
    ) {
    }

    public function handle(EndEmployeePositionCommand|Command $command): void
    {
        /** @var EndEmployeePositionCommand $command */
        $this->service->end($command->employee, $command->id, $command->version, $command->through, $command->reason);
    }
}
