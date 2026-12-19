<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\ProfileUpdateRequestService;

final readonly class ActOnProfileUpdateRequestCommandHandler implements CommandHandler
{
    public function __construct(private ProfileUpdateRequestService $requests)
    {
    }

    public function handle(ActOnProfileUpdateRequestCommand|Command $command): void
    {
        /** @var ActOnProfileUpdateRequestCommand $command */
        $this->requests->act(
            $command->person,
            $command->requestId,
            $command->staff,
            $command->action,
            $command->version,
            $command->message,
        );
    }
}
