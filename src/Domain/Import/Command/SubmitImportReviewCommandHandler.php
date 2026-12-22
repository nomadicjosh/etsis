<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class SubmitImportReviewCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(SubmitImportReviewCommand|Command $command): void
    {
        /** @var SubmitImportReviewCommand $command */
        $this->queue->submit($command->token);
    }
}
