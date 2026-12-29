<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedStudentReview;

final readonly class VerifyImportedStudentJobCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedStudentReview $review,
    ) {
    }

    public function handle(VerifyImportedStudentJobCommand|Command $command): void
    {
        /** @var VerifyImportedStudentJobCommand $command */
        $this->review->verifyJob($command->job, $command->expected, $command->reason);
    }
}
