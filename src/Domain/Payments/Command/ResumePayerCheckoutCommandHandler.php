<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\PayerSessionService;

final readonly class ResumePayerCheckoutCommandHandler implements CommandHandler
{
    public function __construct(
        private PayerSessionService $sessions,
    ) {
    }

    public function handle(ResumePayerCheckoutCommand|Command $command): void
    {
        /** @var ResumePayerCheckoutCommand $c */
        $c = $command;
        $this->sessions->resume($c->cookie);
    }
}
