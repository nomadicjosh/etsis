<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\AccountSetupService;

final readonly class ReissueAccountSetupCommandHandler implements CommandHandler
{
    public function __construct(
        private AccountSetupService $setups,
    ) {
    }

    public function handle(ReissueAccountSetupCommand|Command $command): void
    {
        /** @var ReissueAccountSetupCommand $command */
        $this->setups->reissue($command->person);
    }
}
