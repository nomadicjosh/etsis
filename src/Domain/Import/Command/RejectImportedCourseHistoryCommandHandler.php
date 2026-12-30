<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedCourseHistoryReview;

final readonly class RejectImportedCourseHistoryCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedCourseHistoryReview $review,
    ) {
    }

    public function handle(RejectImportedCourseHistoryCommand|Command $command): void
    {
        /** @var RejectImportedCourseHistoryCommand $command */
        $this->review->reject($command->record, $command->version, $command->reason);
    }
}
