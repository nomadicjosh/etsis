<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\TimesheetService;
use Domain\Scheduling\TimeSlot;

final readonly class SubmitTimeCommandHandler implements CommandHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(SubmitTimeCommand|Command $command): void
    {
        /** @var SubmitTimeCommand $command */
        $this->service->submit(
            $command->employee,
            new TimeSlot($command->startsAt, $command->endsAt),
            $command->operation,
            $command->position,
            $command->positionVersion
        );
    }
}
