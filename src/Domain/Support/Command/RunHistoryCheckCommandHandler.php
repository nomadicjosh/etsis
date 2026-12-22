<?php

declare(strict_types=1);

namespace Domain\Support\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Support\Service\HistoryCheckService;

final readonly class RunHistoryCheckCommandHandler implements CommandHandler
{
    public function __construct(
        private HistoryCheckService $checks,
    ) {
    }

    public function handle(RunHistoryCheckCommand|Command $command): void
    {
        /** @var RunHistoryCheckCommand $command */
        $this->checks->run($command->kind, $command->id, $command->receipt);
    }
}
