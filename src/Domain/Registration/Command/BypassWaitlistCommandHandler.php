<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Waitlist\WaitlistBypass;
use Domain\Registration\Waitlist\WaitlistBypassService;

final readonly class BypassWaitlistCommandHandler implements CommandHandler
{
    public function __construct(private WaitlistBypassService $bypasses)
    {
    }

    public function handle(BypassWaitlistCommand|Command $command): void
    {
        /** @var BypassWaitlistCommand $command */
        $this->bypasses->confirm(
            new WaitlistBypass(
                $command->section,
                $command->student,
                $command->person,
                $command->entry,
                $command->operation,
                $command->version,
                $command->assessmentRevision,
                $command->reason,
                $command->reviewToken,
            ),
        );
    }
}
