<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\BillingBatchService;

final readonly class ConfirmBillingBatchCommandHandler implements CommandHandler
{
    public function __construct(
        private BillingBatchService $batches,
    ) {
    }

    public function handle(ConfirmBillingBatchCommand|Command $command): void
    {
        /** @var ConfirmBillingBatchCommand $command */
        $this->batches->confirm($command->token);
    }
}
