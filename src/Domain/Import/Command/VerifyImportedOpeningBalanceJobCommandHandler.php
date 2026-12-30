<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedOpeningBalanceReview;

final readonly class VerifyImportedOpeningBalanceJobCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedOpeningBalanceReview $review,
    ) {
    }

    public function handle(VerifyImportedOpeningBalanceJobCommand|Command $command): void
    {
        /** @var VerifyImportedOpeningBalanceJobCommand $command */
        $this->review->verifyJob($command->job, $command->expected, $command->reason);
    }
}
