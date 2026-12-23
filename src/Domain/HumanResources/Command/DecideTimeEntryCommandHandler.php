<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class DecideTimeEntryCommandHandler implements CommandHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(DecideTimeEntryCommand|Command $command): void
    {
        /** @var DecideTimeEntryCommand $command */
        $this->service->decide(
            $command->id,
            $command->approve,
            $command->version,
            $command->reviewRevision,
            $command->reason
        );
    }
}
