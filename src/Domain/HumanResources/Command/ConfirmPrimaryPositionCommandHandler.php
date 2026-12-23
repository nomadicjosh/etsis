<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\PrimaryPositionService;

final readonly class ConfirmPrimaryPositionCommandHandler implements CommandHandler
{
    public function __construct(
        private PrimaryPositionService $service,
    ) {
    }

    public function handle(ConfirmPrimaryPositionCommand|Command $command): void
    {
        /** @var ConfirmPrimaryPositionCommand $command */
        $this->service->confirm(
            $command->employee,
            $command->operation,
            $command->version,
            $command->position,
            $command->positionVersion,
            $command->reason,
            $command->token
        );
    }
}
