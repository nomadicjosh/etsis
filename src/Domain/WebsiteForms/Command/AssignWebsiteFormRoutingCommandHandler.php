<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\WebsiteForms\Service\WebsiteFormRoutingService;

final readonly class AssignWebsiteFormRoutingCommandHandler implements CommandHandler
{
    public function __construct(
        private WebsiteFormRoutingService $routing,
    ) {
    }

    public function handle(AssignWebsiteFormRoutingCommand|Command $command): void
    {
        /** @var AssignWebsiteFormRoutingCommand $command */
        $this->routing->assign(
            $command->kind,
            $command->scope,
            $command->form,
            $command->user,
            $command->grant,
            $command->expected,
        );
    }
}
