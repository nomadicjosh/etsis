<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class ReadImportNoticeCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(ReadImportNoticeCommand|Command $command): void
    {
        /** @var ReadImportNoticeCommand $command */
        $this->queue->readNotice($command->id);
    }
}
