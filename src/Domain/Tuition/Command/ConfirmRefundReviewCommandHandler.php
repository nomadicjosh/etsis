<?php

declare(strict_types=1);

namespace Domain\Tuition\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Tuition\Service\RefundService;

final readonly class ConfirmRefundReviewCommandHandler implements CommandHandler
{
    public function __construct(
        private RefundService $service,
    ) {
    }

    public function handle(ConfirmRefundReviewCommand|Command $command): void
    {
        /** @var ConfirmRefundReviewCommand $command */
        $this->service->confirm($command->token);
    }
}
