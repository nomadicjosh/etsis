<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class DeleteImportNoticeCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(DeleteImportNoticeCommand|Command $command): void
    {
        /** @var DeleteImportNoticeCommand $command */
        $this->queue->deleteNotice($command->id);
    }
}
