<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\AcademicUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class DeleteAcademicUpdateCommandHandler implements CommandHandler
{
    public function __construct(private AcademicUpdatesService $updates)
    {
    }

    public function handle(DeleteAcademicUpdateCommand|Command $command): void
    {
        /** @var DeleteAcademicUpdateCommand $command */
        $this->updates->delete($command->notice, $command->revision);
    }
}
