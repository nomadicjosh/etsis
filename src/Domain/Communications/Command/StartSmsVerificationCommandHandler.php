<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\SmsPreferencesService;

final readonly class StartSmsVerificationCommandHandler implements CommandHandler
{
    public function __construct(
        private SmsPreferencesService $service,
    ) {
    }

    public function handle(StartSmsVerificationCommand|Command $command): void
    {
        /** @var StartSmsVerificationCommand $command */
        $this->service->start($command->person, $command->version, $command->phone, $command->requested);
    }
}
