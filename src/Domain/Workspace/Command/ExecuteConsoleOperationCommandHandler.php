<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Shared\Operations\ConsoleOperationService;

final readonly class ExecuteConsoleOperationCommandHandler implements CommandHandler
{
    public function __construct(
        private ConsoleOperationService $console,
    ) {
    }

    public function handle(ExecuteConsoleOperationCommand|Command $command): void
    {
        /** @var ExecuteConsoleOperationCommand $command */
        $this->console->execute($command->token);
    }
}
