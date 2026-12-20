<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\LedgerService;

final readonly class AddLedgerAccountCommandHandler implements CommandHandler
{
    public function __construct(
        private LedgerService $ledger,
    ) {
    }

    public function handle(AddLedgerAccountCommand|Command $command): void
    {
        /** @var AddLedgerAccountCommand $command */
        $this->ledger->addAccount($command->code, $command->title, $command->currency, $command->kind, $command->id);
    }
}
