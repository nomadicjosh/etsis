<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\IsirCaseService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RecordIsirCaseActionCommandHandler implements CommandHandler
{
    public function __construct(private IsirCaseService $cases)
    {
    }

    public function handle(RecordIsirCaseActionCommand|Command $command): void
    {
        /** @var RecordIsirCaseActionCommand $command */
        $this->cases->confirm(
            $command->id,
            $command->version,
            $command->action,
            $command->input,
            $command->reason,
            $command->confirmed,
            $command->operation,
            $command->token,
        );
    }
}
