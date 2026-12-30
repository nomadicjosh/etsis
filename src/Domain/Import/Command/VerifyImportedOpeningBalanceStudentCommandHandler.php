<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedOpeningBalanceReview;

final readonly class VerifyImportedOpeningBalanceStudentCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedOpeningBalanceReview $review,
    ) {
    }

    public function handle(VerifyImportedOpeningBalanceStudentCommand|Command $command): void
    {
        /** @var VerifyImportedOpeningBalanceStudentCommand $command */
        $this->review->verifyStudent($command->student, $command->job, $command->expected, $command->reason);
    }
}
