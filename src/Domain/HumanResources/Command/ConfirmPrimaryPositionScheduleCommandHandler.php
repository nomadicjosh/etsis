<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\PrimaryPositionSchedulingService;

final readonly class ConfirmPrimaryPositionScheduleCommandHandler implements CommandHandler
{
    public function __construct(
        private PrimaryPositionSchedulingService $service,
    ) {
    }

    public function handle(ConfirmPrimaryPositionScheduleCommand|Command $command): void
    {
        /** @var ConfirmPrimaryPositionScheduleCommand $command */
        $this->service->confirm(
            $command->employee,
            $command->operation,
            $command->version,
            $command->action,
            $command->position,
            $command->positionVersion,
            $command->effectiveOn,
            $command->reason,
            $command->token
        );
    }
}
