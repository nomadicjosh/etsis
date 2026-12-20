<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\FinancialReviewService;

final readonly class RequestFinancialReviewCommandHandler implements CommandHandler
{
    public function __construct(
        private FinancialReviewService $reviews,
    ) {
    }

    public function handle(RequestFinancialReviewCommand|Command $command): void
    {
        /** @var RequestFinancialReviewCommand $command */
        $this->reviews->request($command->student, $command->hiatus);
    }
}
