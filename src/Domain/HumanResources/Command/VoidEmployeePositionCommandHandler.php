<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\PositionService;

final readonly class VoidEmployeePositionCommandHandler implements CommandHandler
{
    public function __construct(
        private PositionService $service,
    ) {
    }

    public function handle(VoidEmployeePositionCommand|Command $command): void
    {
        /** @var VoidEmployeePositionCommand $command */
        $this->service->setVoid(
            $command->employee,
            $command->id,
            $command->version,
            $command->voided,
            $command->reason
        );
    }
}
