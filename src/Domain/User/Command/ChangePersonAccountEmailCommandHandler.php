<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\PersonAccountEditor;

final readonly class ChangePersonAccountEmailCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonAccountEditor $accounts,
    ) {
    }

    public function handle(ChangePersonAccountEmailCommand|Command $command): void
    {
        /** @var ChangePersonAccountEmailCommand $command */
        $this->accounts->email($command->person, $command->email, $command->version);
    }
}
