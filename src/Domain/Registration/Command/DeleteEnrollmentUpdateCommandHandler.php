<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\EnrollmentUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class DeleteEnrollmentUpdateCommandHandler implements CommandHandler
{
    public function __construct(private EnrollmentUpdatesService $updates)
    {
    }

    public function handle(DeleteEnrollmentUpdateCommand|Command $command): void
    {
        /** @var DeleteEnrollmentUpdateCommand $command */
        $this->updates->delete($command->notice, $command->revision);
    }
}
