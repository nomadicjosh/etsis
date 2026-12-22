<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusContentService;

final readonly class ConfirmCampusContentCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusContentService $content,
    ) {
    }

    public function handle(ConfirmCampusContentCommand|Command $command): void
    {
        /** @var ConfirmCampusContentCommand $command */
        $this->content->confirm(
            $command->id,
            $command->operation,
            $command->action,
            $command->revision,
            $command->window,
            $command->note,
            $command->token,
        );
    }
}
