<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionUpdatesService;

/** The service authorizes the owner and application, locks, records the audit entry and commits. */
final readonly class DeleteAdmissionUpdateCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionUpdatesService $updates)
    {
    }

    public function handle(DeleteAdmissionUpdateCommand|Command $command): void
    {
        /** @var DeleteAdmissionUpdateCommand $command */
        $this->updates->delete($command->notice, $command->application, $command->revision);
    }
}
