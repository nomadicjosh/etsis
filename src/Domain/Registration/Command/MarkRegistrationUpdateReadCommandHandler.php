<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrationUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class MarkRegistrationUpdateReadCommandHandler implements CommandHandler
{
    public function __construct(private RegistrationUpdatesService $updates)
    {
    }

    public function handle(MarkRegistrationUpdateReadCommand|Command $command): void
    {
        /** @var MarkRegistrationUpdateReadCommand $command */
        $this->updates->read($command->notice, $command->revision);
    }
}
