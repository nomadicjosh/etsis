<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\EmailVerificationService;

final readonly class RequestEmailVerificationCommandHandler implements CommandHandler
{
    public function __construct(
        private EmailVerificationService $verification,
    ) {
    }

    public function handle(RequestEmailVerificationCommand|Command $command): void
    {
        /** @var RequestEmailVerificationCommand $command */
        $this->verification->request($command->version);
    }
}
