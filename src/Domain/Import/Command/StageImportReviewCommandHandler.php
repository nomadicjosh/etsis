<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportQueueService;

final readonly class StageImportReviewCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportQueueService $queue,
    ) {
    }

    public function handle(StageImportReviewCommand|Command $command): void
    {
        /** @var StageImportReviewCommand $command */
        $this->queue->stageReview(
            $command->id,
            $command->secret,
            $command->target,
            $command->request,
            $command->preview,
        );
    }
}
