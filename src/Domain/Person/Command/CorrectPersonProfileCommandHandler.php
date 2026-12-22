<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonProfileEditor;

final readonly class CorrectPersonProfileCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonProfileEditor $people,
    ) {
    }

    public function handle(CorrectPersonProfileCommand|Command $command): void
    {
        /** @var CorrectPersonProfileCommand $command */
        $this->people->save(
            $command->id,
            $command->givenName,
            $command->familyName,
            $command->restricted,
            $command->revision,
            $command->reason,
        );
    }
}
