<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonContactService;

final readonly class SaveStaffContactCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonContactService $contacts,
    ) {
    }

    public function handle(SaveStaffContactCommand|Command $command): void
    {
        /** @var SaveStaffContactCommand $command */
        $this->contacts->staffSave(
            $command->person,
            $command->preferredName,
            $command->phone,
            $command->address,
            $command->version,
        );
    }
}
