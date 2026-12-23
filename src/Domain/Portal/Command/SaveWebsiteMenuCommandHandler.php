<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\NavigationService;

final readonly class SaveWebsiteMenuCommandHandler implements CommandHandler
{
    public function __construct(
        private NavigationService $menus,
    ) {
    }

    public function handle(SaveWebsiteMenuCommand|Command $command): void
    {
        /** @var SaveWebsiteMenuCommand $command */
        $this->menus->save(
            $command->slot,
            $command->tree,
            $command->revision,
        );
    }
}
