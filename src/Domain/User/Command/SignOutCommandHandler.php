<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\InstitutionalLoginAttempts;
use Domain\User\Service\LoginSessionAuthority;

final readonly class SignOutCommandHandler implements CommandHandler
{
    public function __construct(
        private InstitutionalLoginAttempts $attempts,
        private LoginSessionAuthority $sessions,
    ) {
    }

    public function handle(SignOutCommand|Command $command): void
    {
        /** @var SignOutCommand $command */
        $this->attempts->cancel($command->institutionalAttempt);
        $this->sessions->revokeCurrent($command->cookie);
    }
}
