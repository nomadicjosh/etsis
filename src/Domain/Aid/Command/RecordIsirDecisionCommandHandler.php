<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\IsirService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RecordIsirDecisionCommandHandler implements CommandHandler
{
    public function __construct(private IsirService $isir)
    {
    }

    public function handle(RecordIsirDecisionCommand|Command $command): void
    {
        /** @var RecordIsirDecisionCommand $command */
        $this->isir->confirm(
            $command->id,
            $command->version,
            $command->action,
            $command->choice,
            $command->reason,
            $command->operation,
            $command->token,
            $command->verified,
        );
    }
}
