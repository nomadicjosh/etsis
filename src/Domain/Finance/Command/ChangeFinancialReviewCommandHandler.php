<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\FinancialReviewService;

final readonly class ChangeFinancialReviewCommandHandler implements CommandHandler
{
    public function __construct(
        private FinancialReviewService $reviews,
    ) {
    }

    public function handle(ChangeFinancialReviewCommand|Command $command): void
    {
        /** @var ChangeFinancialReviewCommand $command */
        $this->reviews->change(
            $command->id,
            $command->operation,
            $command->version,
            $command->action,
            $command->note,
            $command->postings,
        );
    }
}
