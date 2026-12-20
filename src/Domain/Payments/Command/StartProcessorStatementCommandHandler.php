<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\ProcessorStatementService;

final readonly class StartProcessorStatementCommandHandler implements CommandHandler
{
    public function __construct(
        private ProcessorStatementService $statements,
    ) {
    }

    public function handle(StartProcessorStatementCommand|Command $command): void
    {
        /** @var StartProcessorStatementCommand $command */
        $this->statements->start($command->connection, $command->payout);
    }
}
