<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonPhotoService;

final readonly class DiscardPersonPhotoCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonPhotoService $photos,
    ) {
    }

    public function handle(DiscardPersonPhotoCommand|Command $command): void
    {
        /** @var DiscardPersonPhotoCommand $command */
        $this->photos->discard($command->person, $command->staff, $command->draft);
    }
}
