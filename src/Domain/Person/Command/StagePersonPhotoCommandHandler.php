<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonPhotoService;

final readonly class StagePersonPhotoCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonPhotoService $photos,
    ) {
    }

    public function handle(StagePersonPhotoCommand|Command $command): void
    {
        /** @var StagePersonPhotoCommand $command */
        $this->photos->stageReview(
            $command->draft,
            $command->person,
            $command->staff,
            $command->version,
            $command->source,
            $command->reason,
            $command->bytes,
            $command->filename,
            $command->consent,
        );
    }
}
