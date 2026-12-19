<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StandingUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class DeleteStandingUpdateCommandHandler implements CommandHandler
{
    public function __construct(private StandingUpdatesService $updates)
    {
    }

    public function handle(DeleteStandingUpdateCommand|Command $command): void
    {
        /** @var DeleteStandingUpdateCommand $command */
        $this->updates->delete($command->notice, $command->revision);
    }
}
