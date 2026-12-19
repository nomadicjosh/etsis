<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleLaunchService;

final readonly class BeginMoodleLaunchCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleLaunchService $launches,
    ) {
    }

    public function handle(BeginMoodleLaunchCommand|Command $command): void
    {
        /** @var BeginMoodleLaunchCommand $command */
        $this->launches->begin($command->cookie, $command->ticket);
    }
}
