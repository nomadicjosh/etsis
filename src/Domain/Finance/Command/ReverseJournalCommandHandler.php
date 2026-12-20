<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\LedgerService;

final readonly class ReverseJournalCommandHandler implements CommandHandler
{
    public function __construct(
        private LedgerService $ledger,
    ) {
    }

    public function handle(ReverseJournalCommand|Command $command): void
    {
        /** @var ReverseJournalCommand $command */
        $this->ledger->reverse($command->journal, $command->position, $command->reason);
    }
}
