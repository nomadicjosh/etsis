<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\StudentAccountService;

final readonly class ReverseAccountEntryCommandHandler implements CommandHandler
{
    public function __construct(
        private StudentAccountService $accounts,
    ) {
    }

    public function handle(ReverseAccountEntryCommand|Command $command): void
    {
        /** @var ReverseAccountEntryCommand $command */
        $this->accounts->reverse($command->account, $command->operation, $command->position, $command->reason);
    }
}
