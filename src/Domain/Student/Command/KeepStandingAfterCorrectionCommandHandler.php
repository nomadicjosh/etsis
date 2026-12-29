<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StandingCorrectionReviewService;

final readonly class KeepStandingAfterCorrectionCommandHandler implements CommandHandler
{
    public function __construct(private StandingCorrectionReviewService $reviews)
    {
    }

    public function handle(KeepStandingAfterCorrectionCommand|Command $command): void
    {
        /** @var KeepStandingAfterCorrectionCommand $command */
        $this->reviews->keep($command->review, $command->version, $command->reason, $command->operation);
    }
}
