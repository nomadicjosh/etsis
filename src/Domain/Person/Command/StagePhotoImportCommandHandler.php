<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PhotoImportService;

final readonly class StagePhotoImportCommandHandler implements CommandHandler
{
    public function __construct(
        private PhotoImportService $imports,
    ) {
    }

    public function handle(StagePhotoImportCommand|Command $command): void
    {
        /** @var StagePhotoImportCommand $command */
        $this->imports->stage(
            $command->archive,
            $command->bytes,
            $command->filename,
            $command->match,
            $command->reason,
        );
    }
}
