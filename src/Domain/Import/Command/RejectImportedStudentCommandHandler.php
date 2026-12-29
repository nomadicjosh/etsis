<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedStudentReview;

final readonly class RejectImportedStudentCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedStudentReview $review,
    ) {
    }

    public function handle(RejectImportedStudentCommand|Command $command): void
    {
        /** @var RejectImportedStudentCommand $command */
        $this->review->reject($command->id, $command->version, $command->reason);
    }
}
