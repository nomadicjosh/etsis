<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Exception\AccountCreationUnavailableException;
use Domain\User\Service\UserService;

final readonly class RegisterPublicAccountCommandHandler implements CommandHandler
{
    public function __construct(
        private UserService $users,
    ) {
    }

    public function handle(RegisterPublicAccountCommand|Command $command): void
    {
        /** @var RegisterPublicAccountCommand $command */
        if (!$this->users->createAccount($command->account)) {
            throw new AccountCreationUnavailableException();
        }
    }
}
