<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedCourseHistoryReview;

final readonly class CorrectImportedCourseworkCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedCourseHistoryReview $review,
    ) {
    }

    public function handle(CorrectImportedCourseworkCommand|Command $command): void
    {
        /** @var CorrectImportedCourseworkCommand $command */
        $this->review->correct(
            $command->record,
            $command->version,
            $command->attemptedMilli,
            $command->gradeCode,
            $command->reason,
        );
    }
}
