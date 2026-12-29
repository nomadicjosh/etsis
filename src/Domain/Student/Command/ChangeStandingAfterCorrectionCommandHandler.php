<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StandingCorrectionReviewService;

final readonly class ChangeStandingAfterCorrectionCommandHandler implements CommandHandler
{
    public function __construct(private StandingCorrectionReviewService $reviews)
    {
    }

    public function handle(ChangeStandingAfterCorrectionCommand|Command $command): void
    {
        /** @var ChangeStandingAfterCorrectionCommand $command */
        $this->reviews->change(
            $command->review,
            $command->version,
            $command->standingVersion,
            $command->definition,
            $command->reason,
            $command->operation,
        );
    }
}
