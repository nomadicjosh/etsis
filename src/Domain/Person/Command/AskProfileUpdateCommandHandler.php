<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\ProfileUpdateRequestService;

final readonly class AskProfileUpdateCommandHandler implements CommandHandler
{
    public function __construct(private ProfileUpdateRequestService $requests)
    {
    }

    public function handle(AskProfileUpdateCommand|Command $command): void
    {
        /** @var AskProfileUpdateCommand $command */
        $this->requests->ask(
            $command->person,
            $command->requestId,
            $command->area,
            $command->message,
            $command->requestedEmail,
        );
    }
}
