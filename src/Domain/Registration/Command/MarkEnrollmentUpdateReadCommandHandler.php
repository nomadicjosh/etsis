<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\EnrollmentUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class MarkEnrollmentUpdateReadCommandHandler implements CommandHandler
{
    public function __construct(private EnrollmentUpdatesService $updates)
    {
    }

    public function handle(MarkEnrollmentUpdateReadCommand|Command $command): void
    {
        /** @var MarkEnrollmentUpdateReadCommand $command */
        $this->updates->read($command->notice, $command->revision);
    }
}
