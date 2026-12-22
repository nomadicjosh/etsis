<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\UserService;

final readonly class DestroyAdminUserCommandHandler implements CommandHandler
{
    public function __construct(private UserService $service)
    {
    }

    public function handle(Command $command): void
    {
        if (!$command instanceof DestroyAdminUserCommand) {
            throw new \InvalidArgumentException('Unexpected command.');
        }
        $this->service->deleteUser($command->data);
    }
}
