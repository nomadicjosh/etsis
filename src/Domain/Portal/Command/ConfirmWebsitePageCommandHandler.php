<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\PagePublicationService;

final readonly class ConfirmWebsitePageCommandHandler implements CommandHandler
{
    public function __construct(
        private PagePublicationService $pages,
    ) {
    }

    public function handle(ConfirmWebsitePageCommand|Command $command): void
    {
        /** @var ConfirmWebsitePageCommand $command */
        $this->pages->confirm(
            $command->page,
            $command->operation,
            $command->action,
            $command->revision,
            $command->window,
            $command->note,
            $command->token,
        );
    }
}
