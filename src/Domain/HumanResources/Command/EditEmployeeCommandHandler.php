<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class EditEmployeeCommandHandler implements CommandHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(EditEmployeeCommand|Command $command): void
    {
        /** @var EditEmployeeCommand $command */
        $this->service->editEmployee(
            $command->id,
            $command->jobTitle,
            $command->active,
            $command->revision,
            $command->reason
        );
    }
}
