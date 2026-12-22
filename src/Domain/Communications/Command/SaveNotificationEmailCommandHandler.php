<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\NotificationEmailService;

final readonly class SaveNotificationEmailCommandHandler implements CommandHandler
{
    public function __construct(
        private NotificationEmailService $service,
    ) {
    }

    public function handle(SaveNotificationEmailCommand|Command $command): void
    {
        /** @var SaveNotificationEmailCommand $command */
        $this->service->save($command->person, $command->version, $command->enabled);
    }
}
