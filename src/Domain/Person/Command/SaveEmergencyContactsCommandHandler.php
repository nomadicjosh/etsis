<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\EmergencyContactsService;

final readonly class SaveEmergencyContactsCommandHandler implements CommandHandler
{
    public function __construct(
        private EmergencyContactsService $contacts,
    ) {
    }

    public function handle(SaveEmergencyContactsCommand|Command $command): void
    {
        /** @var SaveEmergencyContactsCommand $command */
        if ($command->staff) {
            $this->contacts->staffSave($command->person, $command->contacts, $command->version);
            return;
        }
        $this->contacts->save($command->contacts, $command->version, $command->person);
    }
}
