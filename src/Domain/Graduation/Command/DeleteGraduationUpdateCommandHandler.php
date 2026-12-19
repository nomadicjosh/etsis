<?php

declare(strict_types=1);

namespace Domain\Graduation\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Graduation\Service\GraduationUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class DeleteGraduationUpdateCommandHandler implements CommandHandler
{
    public function __construct(private GraduationUpdatesService $updates)
    {
    }

    public function handle(DeleteGraduationUpdateCommand|Command $command): void
    {
        /** @var DeleteGraduationUpdateCommand $command */
        $this->updates->delete($command->notice, $command->revision);
    }
}
