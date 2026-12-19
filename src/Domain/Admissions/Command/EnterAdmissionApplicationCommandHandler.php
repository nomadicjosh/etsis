<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionsService;

final readonly class EnterAdmissionApplicationCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionsService $admissions)
    {
    }

    public function handle(EnterAdmissionApplicationCommand|Command $command): void
    {
        /** @var EnterAdmissionApplicationCommand $command */
        $this->admissions->apply($command->person, $command->program, $command->entryTerm, $command->application);
    }
}
