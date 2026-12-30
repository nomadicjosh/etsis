<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedCourseHistoryReview;

final readonly class VerifyImportedCourseHistoryJobCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedCourseHistoryReview $review,
    ) {
    }

    public function handle(VerifyImportedCourseHistoryJobCommand|Command $command): void
    {
        /** @var VerifyImportedCourseHistoryJobCommand $command */
        $this->review->verifyJob($command->job, $command->expected, $command->reason);
    }
}
