<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedStudentReview;

final readonly class VerifyImportedStudentCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedStudentReview $review,
    ) {
    }

    public function handle(VerifyImportedStudentCommand|Command $command): void
    {
        /** @var VerifyImportedStudentCommand $command */
        $this->review->verify($command->id, $command->version, $command->reason);
    }
}
