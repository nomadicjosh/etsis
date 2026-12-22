<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\DirectoryPrivacyService;

final readonly class ChooseDirectoryPrivacyCommandHandler implements CommandHandler
{
    public function __construct(
        private DirectoryPrivacyService $service,
    ) {
    }

    public function handle(ChooseDirectoryPrivacyCommand|Command $command): void
    {
        /** @var ChooseDirectoryPrivacyCommand $command */
        $this->service->choose($command->choice);
    }
}
