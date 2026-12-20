<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\PayerSessionService;

final readonly class RequestPayerVerificationCommandHandler implements CommandHandler
{
    public function __construct(
        private PayerSessionService $sessions,
    ) {
    }

    public function handle(RequestPayerVerificationCommand|Command $command): void
    {
        /** @var RequestPayerVerificationCommand $c */
        $c = $command;
        $this->sessions->verify($c->cookie);
    }
}
