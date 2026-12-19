<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusService;

final readonly class ConfirmOwnRegistrationCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(ConfirmOwnRegistrationCommand|Command $command): void
    {
        /** @var ConfirmOwnRegistrationCommand $command */
        $this->campus->register(
            $command->student,
            $command->section,
            $command->operation,
            $command->revision,
            $command->reviewToken,
            $command->creditsMilli,
            $command->basis,
            $command->assignment,
        );
    }
}
