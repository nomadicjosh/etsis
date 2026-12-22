<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\NotificationPreferencesService;

final readonly class SaveNotificationPreferencesCommandHandler implements CommandHandler
{
    public function __construct(
        private NotificationPreferencesService $service,
    ) {
    }

    public function handle(SaveNotificationPreferencesCommand|Command $command): void
    {
        /** @var SaveNotificationPreferencesCommand $command */
        $this->service->save($command->person, $command->revision, $command->preferences, $command->ownerOnly);
    }
}
