<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionUpdatesService;

/** The service authorizes the owner and application, locks, records the audit entry and commits. */
final readonly class MarkAdmissionUpdateReadCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionUpdatesService $updates)
    {
    }

    public function handle(MarkAdmissionUpdateReadCommand|Command $command): void
    {
        /** @var MarkAdmissionUpdateReadCommand $command */
        $this->updates->read($command->notice, $command->application, $command->revision);
    }
}
