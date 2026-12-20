<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodlePersonLinkService;

final readonly class ApproveMoodlePersonLinkCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodlePersonLinkService $links,
    ) {
    }

    public function handle(ApproveMoodlePersonLinkCommand|Command $command): void
    {
        /** @var ApproveMoodlePersonLinkCommand $command */
        $this->links->confirm($command->person, $command->token);
    }
}
