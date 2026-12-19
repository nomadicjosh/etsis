<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class SetWaitlistPolicyCommandHandler implements CommandHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(SetWaitlistPolicyCommand|Command $command): void
    {
        /** @var SetWaitlistPolicyCommand $command */
        $this->waitlists->confirmPolicy(
            $command->section,
            $command->operation,
            $command->policy,
            $command->version,
            $command->reason,
            $command->reviewToken,
        );
    }
}
