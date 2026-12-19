<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrationSchedulePolicyService;

final readonly class SaveRegistrationSchedulePolicyCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrationSchedulePolicyService $policies,
    ) {
    }

    public function handle(SaveRegistrationSchedulePolicyCommand|Command $command): void
    {
        /** @var SaveRegistrationSchedulePolicyCommand $command */
        $this->policies->save($command->mode, $command->revision, $command->corequisites, $command->facultyMode);
    }
}
