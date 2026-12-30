<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Import\Service\ImportedOpeningBalanceReview;

final readonly class RejectImportedOpeningBalanceCommandHandler implements CommandHandler
{
    public function __construct(
        private ImportedOpeningBalanceReview $review,
    ) {
    }

    public function handle(RejectImportedOpeningBalanceCommand|Command $command): void
    {
        /** @var RejectImportedOpeningBalanceCommand $command */
        $this->review->reject($command->record, $command->version, $command->reason);
    }
}
