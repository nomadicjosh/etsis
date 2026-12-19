<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\ProfileUpdateRequestService;

final readonly class RequestProfileUpdateCommandHandler implements CommandHandler
{
    public function __construct(private ProfileUpdateRequestService $requests)
    {
    }

    public function handle(RequestProfileUpdateCommand|Command $command): void
    {
        /** @var RequestProfileUpdateCommand $command */
        $this->requests->request($command->person, $command->requestId, $command->area, $command->message);
    }
}
