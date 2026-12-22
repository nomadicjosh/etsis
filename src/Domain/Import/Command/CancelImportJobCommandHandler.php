<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class CancelImportJobCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(CancelImportJobCommand|Command $command): void
    {
        /** @var CancelImportJobCommand $command */
        $this->queue->cancel($command->id);
    }
}
