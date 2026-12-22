<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\SmsSettingsService;

final readonly class ConfirmSmsSettingsCommandHandler implements CommandHandler
{
    public function __construct(
        private SmsSettingsService $service,
    ) {
    }

    public function handle(ConfirmSmsSettingsCommand|Command $command): void
    {
        /** @var ConfirmSmsSettingsCommand $command */
        $this->service->confirm($command->reviewToken);
    }
}
