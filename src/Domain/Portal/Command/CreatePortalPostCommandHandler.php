<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\PortalService;

final readonly class CreatePortalPostCommandHandler implements CommandHandler
{
    public function __construct(
        private PortalService $portal,
    ) {
    }

    public function handle(CreatePortalPostCommand|Command $command): void
    {
        /** @var CreatePortalPostCommand $command */
        $this->portal->create(
            $command->kind,
            $command->code,
            $command->title,
            $command->content,
            "plain",
            $command->id,
        );
    }
}
