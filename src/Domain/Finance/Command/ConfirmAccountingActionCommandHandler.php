<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class ConfirmAccountingActionCommandHandler implements CommandHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    public function handle(ConfirmAccountingActionCommand|Command $command): void
    {
        /** @var ConfirmAccountingActionCommand $command */
        $this->ledger->confirm($command->token);
    }
}
