<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\NotificationEmailService;

final readonly class ManageNotificationEmailJobCommandHandler implements CommandHandler
{
    public function __construct(
        private NotificationEmailService $service,
    ) {
    }

    public function handle(ManageNotificationEmailJobCommand|Command $command): void
    {
        /** @var ManageNotificationEmailJobCommand $command */
        $this->service->manage(
            $command->person,
            $command->job,
            $command->version,
            $command->retry,
            $command->acknowledgeDuplicate,
        );
    }
}
