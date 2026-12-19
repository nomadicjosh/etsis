<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\AcademicUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class MarkAcademicUpdateReadCommandHandler implements CommandHandler
{
    public function __construct(private AcademicUpdatesService $updates)
    {
    }

    public function handle(MarkAcademicUpdateReadCommand|Command $command): void
    {
        /** @var MarkAcademicUpdateReadCommand $command */
        $this->updates->read($command->notice, $command->revision);
    }
}
