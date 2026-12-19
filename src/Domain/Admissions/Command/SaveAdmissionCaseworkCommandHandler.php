<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionCaseworkService;

final readonly class SaveAdmissionCaseworkCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionCaseworkService $casework)
    {
    }

    public function handle(SaveAdmissionCaseworkCommand|Command $command): void
    {
        /** @var SaveAdmissionCaseworkCommand $command */
        $this->casework->save(
            $command->application,
            $command->values,
            $command->version,
            $command->claim,
            $command->assignee,
            $command->assigneePerson,
        );
    }
}
