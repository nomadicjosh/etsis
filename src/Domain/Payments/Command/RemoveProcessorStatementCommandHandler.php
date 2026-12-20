<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\ProcessorStatementService;

final readonly class RemoveProcessorStatementCommandHandler implements CommandHandler
{
    public function __construct(
        private ProcessorStatementService $statements,
    ) {
    }

    public function handle(RemoveProcessorStatementCommand|Command $command): void
    {
        /** @var RemoveProcessorStatementCommand $command */
        $this->statements->remove($command->id, $command->version);
    }
}
