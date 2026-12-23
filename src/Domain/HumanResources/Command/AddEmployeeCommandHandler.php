<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class AddEmployeeCommandHandler implements CommandHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(AddEmployeeCommand|Command $command): void
    {
        /** @var AddEmployeeCommand $command */
        $this->service->addEmployee($command->person, $command->jobTitle, $command->id);
    }
}
