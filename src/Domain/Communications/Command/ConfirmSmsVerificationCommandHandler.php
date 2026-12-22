<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Communications\Service\SmsPreferencesService;

final readonly class ConfirmSmsVerificationCommandHandler implements CommandHandler
{
    public function __construct(
        private SmsPreferencesService $service,
    ) {
    }

    public function handle(ConfirmSmsVerificationCommand|Command $command): void
    {
        /** @var ConfirmSmsVerificationCommand $command */
        $this->service->confirm($command->person, $command->version, $command->code, $command->consent);
    }
}
