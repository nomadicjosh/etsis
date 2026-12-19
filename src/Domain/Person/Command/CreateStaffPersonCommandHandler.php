<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonRegistrationService;

final readonly class CreateStaffPersonCommandHandler implements CommandHandler
{
    public function __construct(private PersonRegistrationService $registration)
    {
    }

    public function handle(CreateStaffPersonCommand|Command $command): void
    {
        /** @var CreateStaffPersonCommand $command */
        $this->registration->staff(
            $command->operation,
            $command->givenName,
            $command->familyName,
            $command->email,
            $command->institutionalId,
        );
    }
}
