<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleAccountRequestService;

final readonly class RequestMoodleAccountCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleAccountRequestService $requests,
    ) {
    }

    public function handle(RequestMoodleAccountCommand|Command $command): void
    {
        /** @var RequestMoodleAccountCommand $command */
        $this->requests->confirm($command->person, $command->token);
    }
}
