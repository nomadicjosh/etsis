<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\LedgerLine;
use Domain\Finance\Service\LedgerService;

final readonly class PostJournalCommandHandler implements CommandHandler
{
    public function __construct(
        private LedgerService $ledger,
    ) {
    }

    public function handle(PostJournalCommand|Command $command): void
    {
        /** @var PostJournalCommand $command */
        $this->ledger->post(
            $command->operation,
            $command->reference,
            $command->postedOn,
            array_map(
                static fn(array $line): LedgerLine => new LedgerLine($line["account_id"], $line["amount"]),
                $command->lines,
            ),
            $command->reason,
        );
    }
}
