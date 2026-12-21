<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\EmailVerificationService;

final readonly class ConfirmEmailVerificationCommandHandler implements CommandHandler
{
    public function __construct(
        private EmailVerificationService $verification,
    ) {
    }

    public function handle(ConfirmEmailVerificationCommand|Command $command): void
    {
        /** @var ConfirmEmailVerificationCommand $command */
        $this->verification->confirm($command->token);
    }
}
