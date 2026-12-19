<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonContactService;

final readonly class SaveContactDetailsCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonContactService $contacts,
    ) {
    }

    public function handle(SaveContactDetailsCommand|Command $command): void
    {
        /** @var SaveContactDetailsCommand $command */
        $this->contacts->save(
            $command->preferredName,
            $command->phone,
            $command->address,
            $command->version,
            $command->expectedPerson,
        );
    }
}
