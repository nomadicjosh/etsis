<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedCourseHistoryReview;

final readonly class VerifyImportedCourseHistoryStudentCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedCourseHistoryReview $review,
    ) {
    }

    public function handle(VerifyImportedCourseHistoryStudentCommand|Command $command): void
    {
        /** @var VerifyImportedCourseHistoryStudentCommand $command */
        $this->review->verifyStudent($command->student, $command->job, $command->expected, $command->reason);
    }
}
