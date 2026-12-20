<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\StudentAccountService;

final readonly class PostAccountEntryCommandHandler implements CommandHandler
{
    public function __construct(
        private StudentAccountService $accounts,
    ) {
    }

    public function handle(PostAccountEntryCommand|Command $command): void
    {
        /** @var PostAccountEntryCommand $command */
        $this->accounts->post(
            $command->account,
            $command->operation,
            $command->type,
            $command->amount,
            $command->position,
            $command->reason,
            $command->details,
        );
    }
}
