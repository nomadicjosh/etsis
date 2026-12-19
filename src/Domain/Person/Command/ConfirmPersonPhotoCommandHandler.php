<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonPhotoService;

final readonly class ConfirmPersonPhotoCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonPhotoService $photos,
    ) {
    }

    public function handle(ConfirmPersonPhotoCommand|Command $command): void
    {
        /** @var ConfirmPersonPhotoCommand $command */
        $this->photos->confirm($command->person, $command->staff, $command->draft, $command->token);
    }
}
