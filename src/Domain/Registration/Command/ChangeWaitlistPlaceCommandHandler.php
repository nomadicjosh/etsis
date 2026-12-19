<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class ChangeWaitlistPlaceCommandHandler implements CommandHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(ChangeWaitlistPlaceCommand|Command $command): void
    {
        /** @var ChangeWaitlistPlaceCommand $command */
        $this->waitlists->confirm(
            $command->student,
            $command->section,
            $command->operation,
            $command->action,
            $command->staff,
            $command->revision,
            $command->reviewToken,
            $command->reason,
            $command->creditsMilli,
        );
    }
}
