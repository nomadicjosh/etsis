<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\PersonAccountEditor;

final readonly class ChangePersonSignInCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonAccountEditor $accounts,
    ) {
    }

    public function handle(ChangePersonSignInCommand|Command $command): void
    {
        /** @var ChangePersonSignInCommand $command */
        $this->accounts->signIn(
            $command->person,
            $command->enabled,
            $command->version,
            $command->operation,
            $command->reason,
        );
    }
}
