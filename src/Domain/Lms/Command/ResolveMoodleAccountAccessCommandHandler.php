<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleAccountResolutionService;

final readonly class ResolveMoodleAccountAccessCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleAccountResolutionService $resolutions,
    ) {
    }

    public function handle(ResolveMoodleAccountAccessCommand|Command $command): void
    {
        /** @var ResolveMoodleAccountAccessCommand $command */
        $this->resolutions->confirm($command->person, $command->token);
    }
}
