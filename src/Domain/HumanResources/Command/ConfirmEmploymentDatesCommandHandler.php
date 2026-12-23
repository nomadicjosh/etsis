<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\EmploymentDatesService;

final readonly class ConfirmEmploymentDatesCommandHandler implements CommandHandler
{
    public function __construct(
        private EmploymentDatesService $service,
    ) {
    }

    public function handle(ConfirmEmploymentDatesCommand|Command $command): void
    {
        /** @var ConfirmEmploymentDatesCommand $command */
        $this->service->confirm(
            $command->employee,
            $command->period,
            $command->version,
            $command->from,
            $command->through,
            $command->voided,
            $command->reason,
            $command->positionRevision
        );
    }
}
