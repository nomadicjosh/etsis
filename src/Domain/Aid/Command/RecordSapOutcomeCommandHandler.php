<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\SapOutcomeService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RecordSapOutcomeCommandHandler implements CommandHandler
{
    public function __construct(private SapOutcomeService $outcomes)
    {
    }

    public function handle(RecordSapOutcomeCommand|Command $command): void
    {
        /** @var RecordSapOutcomeCommand $command */
        $this->outcomes->confirm(
            $command->id,
            $command->version,
            $command->student,
            $command->input,
            $command->reason,
            $command->operation,
            $command->token,
            $command->mode,
        );
    }
}
