<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrationWindowService;

final readonly class PublishRegistrationWindowCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrationWindowService $windows,
    ) {
    }

    public function handle(PublishRegistrationWindowCommand|Command $command): void
    {
        /** @var PublishRegistrationWindowCommand $command */
        $this->windows->publish($command->term, $command->reviewToken);
    }
}
