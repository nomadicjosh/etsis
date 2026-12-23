<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\NavigationService;

final readonly class PublishWebsiteMenuCommandHandler implements CommandHandler
{
    public function __construct(
        private NavigationService $menus,
    ) {
    }

    public function handle(PublishWebsiteMenuCommand|Command $command): void
    {
        /** @var PublishWebsiteMenuCommand $command */
        $this->menus->publish(
            $command->slot,
            $command->operation,
            $command->revision,
            $command->token,
        );
    }
}
