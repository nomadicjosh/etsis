<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\PersonAccountEditor;

final readonly class ChangePersonAccountPasswordCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonAccountEditor $accounts,
    ) {
    }

    public function handle(ChangePersonAccountPasswordCommand|Command $command): void
    {
        /** @var ChangePersonAccountPasswordCommand $command */
        $this->accounts->password($command->person, $command->password, $command->version, $command->current);
    }
}
