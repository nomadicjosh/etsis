<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\AccountSetupService;

final readonly class CompleteAccountSetupCommandHandler implements CommandHandler
{
    public function __construct(
        private AccountSetupService $setups,
    ) {
    }

    public function handle(CompleteAccountSetupCommand|Command $command): void
    {
        /** @var CompleteAccountSetupCommand $command */
        $this->setups->complete($command->token, $command->password);
    }
}
