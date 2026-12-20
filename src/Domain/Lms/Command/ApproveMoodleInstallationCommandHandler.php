<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleBindingService;

final readonly class ApproveMoodleInstallationCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleBindingService $bindings,
    ) {
    }

    public function handle(ApproveMoodleInstallationCommand|Command $command): void
    {
        /** @var ApproveMoodleInstallationCommand $command */
        $this->bindings->confirm($command->token);
    }
}
